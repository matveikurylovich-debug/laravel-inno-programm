package rabbitmq

import (
	"context"
	"fmt"
	"io"
	"log/slog"

	amqp "github.com/rabbitmq/amqp091-go"

	"analytics-service/internal/config"
)

// Replay reads analytics.events.dlq. Without publish, every message is printed
// and returned to the queue. With publish, each message is sent back to the
// analytics exchange under its original routing key and then acknowledged.
func Replay(ctx context.Context, cfg config.Rabbit, publish bool, out io.Writer) error {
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

	queue, err := channel.QueueDeclarePassive(dlqName, false, false, false, false, nil)
	if err != nil {
		return err
	}
	if queue.Messages == 0 {
		slog.Info("analytics dlq is empty", "queue", dlqName)
		return nil
	}

	held := make([]amqp.Delivery, 0, queue.Messages)
	for range queue.Messages {
		delivery, ok, getErr := channel.Get(dlqName, false)
		if getErr != nil {
			return getErr
		}
		if !ok {
			break
		}
		held = append(held, delivery)
	}

	for _, delivery := range held {
		if _, err := fmt.Fprintln(out, string(delivery.Body)); err != nil {
			_ = delivery.Nack(false, true)
			return err
		}
		if !publish {
			if err := delivery.Nack(false, true); err != nil {
				return err
			}
			continue
		}

		key := originalRoutingKey(delivery.Headers)
		if key == "" {
			slog.Error("analytics dlq message has no routing key and stays in the queue")
			if err := delivery.Nack(false, true); err != nil {
				return err
			}
			continue
		}
		if err := channel.PublishWithContext(ctx, cfg.Exchange, key, false, false, amqp.Publishing{
			ContentType: "application/json",
			Body:        delivery.Body,
		}); err != nil {
			_ = delivery.Nack(false, true)
			return err
		}
		if err := delivery.Ack(false); err != nil {
			return err
		}
	}

	return nil
}

func originalRoutingKey(headers amqp.Table) string {
	if headers == nil {
		return ""
	}
	deaths, ok := headers["x-death"].([]any)
	if !ok || len(deaths) == 0 {
		return ""
	}
	table, ok := deaths[0].(amqp.Table)
	if !ok {
		return ""
	}
	keys, ok := table["routing-keys"].([]any)
	if !ok || len(keys) == 0 {
		return ""
	}
	key, _ := keys[0].(string)

	return key
}
