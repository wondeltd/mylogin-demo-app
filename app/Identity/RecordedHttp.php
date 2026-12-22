<?php

namespace App\Identity;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

final class RecordedHttp
{
    /**
     * @param  array<string, string>  $form
     * @param  array<string, string>  $shownHeaders
     * @param  array<string, string>  $shownForm
     * @return array{0: ?Response, 1: array<string, mixed>}
     */
    public static function send(PendingRequest $request, string $method, string $url, array $form = [], array $shownHeaders = [], array $shownForm = []): array
    {
        $exchange = [
            'method'  => $method,
            'url'     => $url,
            'headers' => $shownHeaders,
            'form'    => $shownForm === [] ? $form : $shownForm,
        ];

        $request = $request->withoutRedirecting();
        $started = microtime(true);

        try {
            $response = $method === 'POST' ? $request->asForm()->post($url, $form) : $request->get($url);
        } catch (ConnectionException $exception) {
            return [null, [...$exchange, 'error' => $exception->getMessage(), 'ms' => self::since($started)]];
        }

        return [$response, [
            ...$exchange,
            'ms'           => self::since($started),
            'status'       => $response->status(),
            'content_type' => $response->header('Content-Type'),
            'body'         => $response->json() ?? $response->body(),
        ]];
    }

    private static function since(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
