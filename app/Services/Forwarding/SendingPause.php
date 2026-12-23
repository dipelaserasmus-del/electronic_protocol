<?php

namespace App\Services\Forwarding;

use App\Services\Mail\ReceiptRetries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * FR04: when the outgoing mail server does not answer, or refuses the account, no forward is tried for a while; the same minutes as the
 * receipts (R5zl), and their pause counts too: it is the same account.
 */
final class SendingPause
{
    public static function holds(): bool
    {
        return max(self::state()['next_at'], ReceiptRetries::state()['next_at']) > now()->getTimestamp();
    }

    /** @return array{since: ?int, failures: int, blocks: int, next_at: int, blocked: bool} */
    public static function state(): array
    {
        $state = Cache::get(ReceiptRetries::key('forwards-state'));

        return (is_array($state) ? $state : []) + ['since' => null, 'failures' => 0, 'blocks' => 0, 'next_at' => 0, 'blocked' => false];
    }

    public static function begin(string $error, bool $blocked): void
    {
        $state = self::state();
        if ($state['since'] === null) {
            Log::warning('forwards:send: e-mails to forward wait, the outgoing mail server could not be used: '.$error);
        }
        $steps = $blocked ? ReceiptRetries::BLOCKED_RETRY : ReceiptRetries::RETRY;
        $wait = $steps[min($blocked ? $state['blocks'] : $state['failures'], count($steps) - 1)];
        // the blocks are remembered for a day, also through a success in between: each pause is longer
        Cache::put(ReceiptRetries::key('forwards-state'), ['since' => $state['since'] ?? now()->getTimestamp(), 'failures' => $state['failures'] + 1,
            'blocks' => $state['blocks'] + ($blocked ? 1 : 0), 'blocked' => $blocked, 'next_at' => now()->startOfMinute()->addMinutes($wait)->getTimestamp()], now()->addDay());
    }

    public static function end(): void
    {
        $state = self::state();
        if ($state['since'] !== null) {
            Log::info('forwards:send: the outgoing mail server answers again');
            Cache::put(ReceiptRetries::key('forwards-state'), ['blocks' => $state['blocks']], now()->addDay());
        }
    }

    /** By hand: ask the server at the next run */
    public static function forget(): void
    {
        Cache::forget(ReceiptRetries::key('forwards-state'));
    }
}
