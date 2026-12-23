<?php declare(strict_types=1);

namespace App\Metrics\Http;

use App\Metrics\Recorder;
use Generator;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\HttpClient\AsyncDecoratorTrait;
use Symfony\Component\HttpClient\Response\AsyncContext;
use Symfony\Component\HttpClient\Response\AsyncResponse;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;
use Symfony\Contracts\Service\ResetInterface;

#[AsDecorator('http_client.transport')]
final class Client implements HttpClientInterface, ResetInterface
{
    use AsyncDecoratorTrait {
        stream as private streamAsync;
    }

    public function __construct(
        private HttpClientInterface $client,
        private readonly Recorder $recorder,
        private readonly Stats $stats,
    ) {}

    #[Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if (!$this->recorder->isEnabled()) {
            return $this->client->request($method, $url, $options);
        }

        $counted = 0.0;
        $passthru = function (ChunkInterface $chunk, AsyncContext $context) use (&$counted): Generator {
            $total = (float) $context->getInfo('total_time') * 1000;
            $this->stats->record($total - $counted);
            $counted = max($counted, $total);

            yield $chunk;
        };

        return new AsyncResponse($this->client, $method, $url, $options, $passthru);
    }

    #[Override]
    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        if (!$this->recorder->isEnabled()) {
            return $this->client->stream($responses, $timeout);
        }

        return $this->streamAsync($responses, $timeout);
    }
}
