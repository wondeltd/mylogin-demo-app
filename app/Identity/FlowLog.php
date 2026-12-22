<?php

namespace App\Identity;

use App\Models\IdentityClient;
use App\Models\IdentityFlow;

final class FlowLog
{
    public function __construct(public readonly IdentityFlow $flow) {}

    public static function start(IdentityClient $client, string $kind): self
    {
        $flow = $client->flows()->create([
            'kind'   => $kind,
            'status' => IdentityFlow::RUNNING,
            'steps'  => [],
        ]);

        session()->put('identity.flow', $flow->id);

        return new self($flow);
    }

    /**
     * @param  array<string, mixed>  $rows
     * @param  list<array{label: string, passed: bool, detail: string}>  $checks
     * @param  list<array<string, mixed>>  $exchanges
     * @param  array<string, mixed>  $blocks
     */
    public function passed(string $title, string $summary, array $rows = [], array $checks = [], array $exchanges = [], array $blocks = []): void
    {
        $this->add('passed', $title, $summary, $rows, $checks, $exchanges, $blocks);
    }

    /**
     * @param  array<string, mixed>  $rows
     * @param  list<array{label: string, passed: bool, detail: string}>  $checks
     * @param  list<array<string, mixed>>  $exchanges
     * @param  array<string, mixed>  $blocks
     */
    public function failed(string $title, string $summary, array $rows = [], array $checks = [], array $exchanges = [], array $blocks = []): void
    {
        $this->add('failed', $title, $summary, $rows, $checks, $exchanges, $blocks);
        $this->flow->update(['status' => IdentityFlow::FAILED, 'next_url' => null]);
    }

    public function waitFor(string $url): void
    {
        $this->flow->update(['status' => IdentityFlow::WAITING, 'next_url' => $url]);
    }

    public function resume(): void
    {
        $this->flow->update(['status' => IdentityFlow::RUNNING, 'next_url' => null]);
    }

    public function signedIn(): void
    {
        $this->flow->update(['status' => IdentityFlow::SIGNED_IN]);
    }

    /**
     * @param  array<string, mixed>  $rows
     * @param  list<array{label: string, passed: bool, detail: string}>  $checks
     * @param  list<array<string, mixed>>  $exchanges
     * @param  array<string, mixed>  $blocks
     */
    private function add(string $status, string $title, string $summary, array $rows, array $checks, array $exchanges, array $blocks): void
    {
        $steps = $this->flow->steps;
        $steps[] = [
            'at'        => now()->format('H:i:s.v'),
            'status'    => $status,
            'title'     => $title,
            'summary'   => $summary,
            'rows'      => $rows,
            'checks'    => $checks,
            'exchanges' => $exchanges,
            'blocks'    => $blocks,
        ];

        $this->flow->update(['steps' => $steps]);
    }
}
