package main

import (
	"context"
	"flag"
	"fmt"
	"os"

	"analytics-service/internal/broker/rabbitmq"
	"analytics-service/internal/config"
)

func replayDLQ(args []string) int {
	flags := flag.NewFlagSet("replay-dlq", flag.ContinueOnError)
	publish := flags.Bool("replay", false, "republish DLQ messages to the analytics exchange")
	if err := flags.Parse(args); err != nil {
		return 2
	}

	cfg := config.Load()
	if cfg.Rabbit.URL == "" || cfg.Rabbit.Exchange == "" {
		fmt.Fprintln(os.Stderr, "RABBITMQ_URL and RABBITMQ_EXCHANGE are required")
		return 1
	}

	if err := rabbitmq.Replay(context.Background(), cfg.Rabbit, *publish, os.Stdout); err != nil {
		fmt.Fprintf(os.Stderr, "analytics replay-dlq: %v\n", err)
		return 1
	}

	return 0
}
