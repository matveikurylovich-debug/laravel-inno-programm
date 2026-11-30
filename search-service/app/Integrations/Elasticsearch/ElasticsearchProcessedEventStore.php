<?php

declare(strict_types=1);

namespace App\Integrations\Elasticsearch;

use App\Contracts\ProcessedEventStore;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Response\Elasticsearch;

class ElasticsearchProcessedEventStore implements ProcessedEventStore
{
    private const string INDEX = 'search_inbox';

    private bool $indexReady = false;

    public function __construct(private readonly Client $client) {}

    public function claim(string $eventId): bool
    {
        $this->ensureIndex();

        try {
            $this->client->index([
                'index' => self::INDEX,
                'id' => $eventId,
                'op_type' => 'create',
                'body' => ['processed_at' => gmdate('c')],
            ]);

            return true;
        } catch (ClientResponseException $exception) {
            if ($exception->getCode() === 409) {
                return false;
            }

            throw $exception;
        }
    }

    public function release(string $eventId): void
    {
        try {
            $this->client->delete([
                'index' => self::INDEX,
                'id' => $eventId,
            ]);
        } catch (ClientResponseException $exception) {
            if ($exception->getCode() !== 404) {
                throw $exception;
            }
        }
    }

    private function ensureIndex(): void
    {
        if ($this->indexReady) {
            return;
        }

        /** @var Elasticsearch $exists */
        $exists = $this->client->indices()->exists(['index' => self::INDEX]);
        if (! $exists->asBool()) {
            $this->client->indices()->create([
                'index' => self::INDEX,
                'body' => [
                    'mappings' => [
                        'properties' => [
                            'processed_at' => ['type' => 'date'],
                        ],
                    ],
                ],
            ]);
        }

        $this->indexReady = true;
    }
}
