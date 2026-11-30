package rabbitmq

import (
	"context"
	"errors"
	"log/slog"
	"sync/atomic"
	"time"

	amqp "github.com/rabbitmq/amqp091-go"

	"analytics-service/internal/config"
	"analytics-service/internal/domain"
)

const (
	// v2: a new name so an existing classic queue analytics.events is not redeclared as quorum.
	queueName       = "analytics.events.v2"
	legacyQueueName = "analytics.events"
	dlxName         = "analytics.events.dlx"
	dlqName         = "analytics.events.dlq"
)

var (
	batchLimit     = 500
	batchWait      = time.Second
	backoffInitial = time.Second
	backoffMax     = 30 * time.Second
	connected      atomic.Bool
	dlqMessages    atomic.Int64
	routingKeys    = []string{
		domain.UserRegisteredName,
		domain.OrderCreatedName,
		domain.OrderPaidName,
		domain.OrderCancelledName,
		domain.OrderRefundedName,
		domain.SearchPerformedName,
	}
)

type Sink interface {
	InsertMany(ctx context.Context, events []domain.Event) error
	Ping(ctx context.Context) error
}

func Connected() bool {
	return connected.Load()
}

func DLQMessages() int64 {
	return dlqMessages.Load()
}

func Run(ctx context.Context, cfg config.Rabbit, sink Sink) error {
	for {
		if err := consume(ctx, cfg, sink); err != nil && ctx.Err() == nil {
			slog.Error("rabbitmq consume failed", "err", err)
		}
		if ctx.Err() != nil {
			return ctx.Err()
		}

		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(2 * time.Second):
		}
	}
}

// RunLegacy inserts messages still sitting in the classic analytics.events queue.
// A missing queue is normal on a fresh broker and is not an error.
func RunLegacy(ctx context.Context, cfg config.Rabbit, sink Sink) error {
	exists, err := legacyQueueExists(cfg)
	if err != nil || !exists {
		if err != nil {
			return err
		}
		slog.Info("legacy analytics queue is absent", "queue", legacyQueueName)
		return nil
	}

	slog.Info("draining legacy analytics queue", "queue", legacyQueueName)
	for {
		if err := consumeNamed(ctx, cfg, sink, legacyQueueName, false); err != nil && ctx.Err() == nil {
			slog.Error("legacy analytics consume failed", "err", err)
		}
		if ctx.Err() != nil {
			return ctx.Err()
		}

		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(2 * time.Second):
		}
	}
}

func legacyQueueExists(cfg config.Rabbit) (bool, error) {
	conn, err := amqp.Dial(cfg.URL)
	if err != nil {
		return false, err
	}
	defer func() { _ = conn.Close() }()

	channel, err := conn.Channel()
	if err != nil {
		return false, err
	}
	defer func() { _ = channel.Close() }()

	_, err = channel.QueueDeclarePassive(legacyQueueName, true, false, false, false, nil)
	if err == nil {
		return true, nil
	}
	var amqpErr *amqp.Error
	if errors.As(err, &amqpErr) && amqpErr.Code == amqp.NotFound {
		return false, nil
	}

	return false, err
}

func consume(ctx context.Context, cfg config.Rabbit, sink Sink) error {
	return consumeNamed(ctx, cfg, sink, queueName, true)
}

func consumeNamed(ctx context.Context, cfg config.Rabbit, sink Sink, queue string, declare bool) error {
	conn, err := amqp.Dial(cfg.URL)
	if err != nil {
		return err
	}
	defer func() { _ = conn.Close() }()

	channel, err := conn.Channel()
	if err != nil {
		return err
	}
	defer func() { _ = channel.Close() }()

	if declare {
		if err := declareTopology(channel, cfg.Exchange); err != nil {
			return err
		}
	}
	if err := channel.Qos(batchLimit, 0, false); err != nil {
		return err
	}

	deliveries, err := channel.Consume(queue, "", false, false, false, false, nil)
	if err != nil {
		return err
	}
	if declare {
		connected.Store(true)
		defer connected.Store(false)
	}
	slog.Info("rabbitmq listening", "queue", queue)

	var depthC <-chan time.Time
	if declare {
		depth := time.NewTicker(30 * time.Second)
		defer depth.Stop()
		depthC = depth.C
		noteDLQ(channel)
	}

	batch := make([]amqp.Delivery, 0, batchLimit)
	timer := time.NewTimer(time.Hour)
	if !timer.Stop() {
		<-timer.C
	}
	defer timer.Stop()

	for {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-depthC:
			noteDLQ(channel)
		case delivery, ok := <-deliveries:
			if !ok {
				return amqp.ErrClosed
			}
			batch = append(batch, delivery)
			if len(batch) == 1 {
				timer.Reset(batchWait)
			}
			if len(batch) >= batchLimit {
				if err := flush(ctx, sink, batch); err != nil {
					return err
				}
				batch = batch[:0]
				if !timer.Stop() {
					select {
					case <-timer.C:
					default:
					}
				}
			}
		case <-timer.C:
			if len(batch) == 0 {
				continue
			}
			if err := flush(ctx, sink, batch); err != nil {
				return err
			}
			batch = batch[:0]
		}
	}
}

func noteDLQ(channel *amqp.Channel) {
	queue, err := channel.QueueDeclarePassive(dlqName, false, false, false, false, nil)
	if err != nil {
		return
	}
	dlqMessages.Store(int64(queue.Messages))
	if queue.Messages > 0 {
		slog.Error("analytics dlq is not empty", "queue", dlqName, "messages", queue.Messages)
	}
}

func declareTopology(channel *amqp.Channel, exchange string) error {
	if err := channel.ExchangeDeclare(exchange, "topic", true, false, false, false, nil); err != nil {
		return err
	}
	if err := channel.ExchangeDeclare(dlxName, "fanout", true, false, false, false, nil); err != nil {
		return err
	}
	queueArgs := amqp.Table{
		"x-queue-type":           "quorum",
		"x-dead-letter-exchange": dlxName,
		"x-delivery-limit":       int32(20),
	}
	if _, err := channel.QueueDeclare(queueName, true, false, false, false, queueArgs); err != nil {
		return err
	}
	if _, err := channel.QueueDeclare(dlqName, true, false, false, false, amqp.Table{"x-queue-type": "quorum"}); err != nil {
		return err
	}
	for _, key := range routingKeys {
		if err := channel.QueueBind(queueName, key, exchange, false, nil); err != nil {
			return err
		}
	}

	return channel.QueueBind(dlqName, "", dlxName, false, nil)
}

func handle(ctx context.Context, sink Sink, delivery amqp.Delivery) {
	if err := flush(ctx, sink, []amqp.Delivery{delivery}); err != nil {
		slog.Error("analytics message was not settled", "err", err)
	}
}

func flush(ctx context.Context, sink Sink, deliveries []amqp.Delivery) error {
	if ctx.Err() != nil {
		return ctx.Err()
	}

	valid := make([]domain.Event, 0, len(deliveries))
	tags := make([]amqp.Delivery, 0, len(deliveries))
	for _, delivery := range deliveries {
		event, err := domain.Parse(delivery.Body)
		if err != nil {
			slog.Error("invalid analytics message", "err", err, "body", string(delivery.Body))
			reject(delivery)
			continue
		}
		valid = append(valid, event)
		tags = append(tags, delivery)
	}
	if len(valid) == 0 {
		return nil
	}

	insertCtx, cancel := context.WithTimeout(context.WithoutCancel(ctx), 10*time.Second)
	err := sink.InsertMany(insertCtx, valid)
	cancel()
	if err == nil {
		return ackBatch(tags[len(tags)-1])
	}
	if errors.Is(err, domain.ErrInvalidEvent) {
		slog.Error("permanent analytics insert error", "err", err)
		for _, delivery := range tags {
			reject(delivery)
		}
		return nil
	}

	slog.Warn("transient analytics insert error", "err", err, "events", len(valid))
	if waitErr := pauseBeforeRequeue(ctx, sink); waitErr != nil {
		return waitErr
	}

	return requeueBatch(tags[len(tags)-1])
}

func pauseBeforeRequeue(ctx context.Context, sink Sink) error {
	delay := backoffInitial
	for {
		pingCtx, cancel := context.WithTimeout(ctx, 2*time.Second)
		err := sink.Ping(pingCtx)
		cancel()
		if err == nil {
			break
		}
		slog.Warn("clickhouse is not ready", "err", err, "delay", delay.String())
		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(delay):
		}
		if delay < backoffMax {
			delay = min(delay*2, backoffMax)
		}
	}

	timer := time.NewTimer(backoffInitial)
	defer timer.Stop()
	select {
	case <-ctx.Done():
		return ctx.Err()
	case <-timer.C:
		return nil
	}
}

func ackBatch(delivery amqp.Delivery) error {
	if err := delivery.Ack(true); err != nil {
		slog.Error("ack failed", "err", err)
		return err
	}

	return nil
}

func requeueBatch(delivery amqp.Delivery) error {
	if err := delivery.Nack(true, true); err != nil {
		slog.Error("nack failed", "err", err)
		return err
	}

	return nil
}

func reject(delivery amqp.Delivery) {
	slog.Error("analytics message moved to dlq", "routing_key", delivery.RoutingKey)
	if err := delivery.Reject(false); err != nil {
		slog.Error("reject failed", "err", err)
	}
}

func batchReady(count int, waited time.Duration) bool {
	return count >= batchLimit || (count > 0 && waited >= batchWait)
}
