<?php

namespace App\Events;

use App\Models\PosTerminal;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class PosDisplayUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * Strictly sanitized public display payload (no costs, profits, or debts).
     *
     * @var array<string, mixed>
     */
    public array $payload;

    public function __construct(
        public readonly string $terminalUuid,
        array $rawPayload,
    ) {
        $this->payload = self::sanitize($rawPayload);
        Cache::put(self::cacheKey($terminalUuid), $this->payload, now()->addHours(12));
    }

    public static function cacheKey(string $terminalUuid): string
    {
        return "erp.pos_display.{$terminalUuid}";
    }

    /**
     * Whitelist only safe customer-facing fields.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        $items = [];
        foreach ($raw['items'] ?? [] as $item) {
            $items[] = [
                'name' => (string) ($item['name'] ?? ''),
                'quantity' => (string) ($item['quantity'] ?? '0'),
                'unit' => (string) ($item['unit'] ?? ''),
                'unit_price' => (int) ($item['unit_price'] ?? 0),
                'discount' => (int) ($item['discount'] ?? 0),
                'line_total' => (int) ($item['line_total'] ?? 0),
            ];
        }

        return [
            'state' => (string) ($raw['state'] ?? 'idle'), // idle, active, completed
            'items' => $items,
            'subtotal' => (int) ($raw['subtotal'] ?? 0),
            'discount' => (int) ($raw['discount'] ?? 0),
            'total' => (int) ($raw['total'] ?? 0),
            'received' => (int) ($raw['received'] ?? 0),
            'change' => (int) ($raw['change'] ?? 0),
            'invoice_number' => isset($raw['invoice_number']) ? (string) $raw['invoice_number'] : null,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    public static function broadcastForTerminal(PosTerminal $terminal, array $rawPayload): void
    {
        event(new self($terminal->uuid, $rawPayload));
    }

    public function broadcastOn(): array
    {
        return [
            new Channel("pos-display.{$this->terminalUuid}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'display.updated';
    }
}
