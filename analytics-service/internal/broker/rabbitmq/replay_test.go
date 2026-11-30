package rabbitmq

import (
	"testing"

	amqp "github.com/rabbitmq/amqp091-go"
	"github.com/stretchr/testify/require"
)

func TestOriginalRoutingKeyReadsTheFirstDeath(t *testing.T) {
	key := originalRoutingKey(amqp.Table{
		"x-death": []any{
			amqp.Table{"routing-keys": []any{"order.paid"}},
		},
	})
	require.Equal(t, "order.paid", key)
}

func TestOriginalRoutingKeyIsEmptyWithoutDeath(t *testing.T) {
	require.Empty(t, originalRoutingKey(nil))
	require.Empty(t, originalRoutingKey(amqp.Table{}))
}
