<?php

namespace App\Actions\Debts;

use App\Enums\FollowUpChannel;
use App\Models\Debt;
use App\Models\User;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;

class PrepareReminder
{
    public function __construct(private LogFollowUp $followUps) {}

    /**
     * The reminder text in the user's language, a link to share it, and a "reminder" entry in the follow-up log (FR-017, research R8).
     *
     * @return array{text: string, share_url: string}
     */
    public function handle(Debt $debt, ?User $actor = null, bool $log = true): array
    {
        $debt->loadMissing(['party', 'workspace', 'installments', 'payments']);
        $next = $debt->nextInstallment();
        $amount = $next !== null ? $next->remaining($debt->currency) : $debt->remaining();

        $text = __('debts.reminder_template', [
            'name' => $debt->party->name,
            'amount' => $this->format($amount),
            'remaining' => $this->format($debt->remaining()),
            'due_on' => ($next?->due_on ?? $debt->due_on)?->translatedFormat('j F Y') ?? '—',
            'title' => $debt->title,
            'workspace' => $debt->workspace->name,
        ]);

        if ($log) {
            $this->followUps->handle($debt, FollowUpChannel::Reminder, $text, actor: $actor);
        }

        return [
            'text' => $text,
            'share_url' => 'https://wa.me/'.$this->internationalNumber($debt->party->phone).'?text='.rawurlencode($text),
        ];
    }

    /**
     * The phone in international form for a WhatsApp link; a local number is left out, so the user picks the chat.
     */
    private function internationalNumber(?string $phone): string
    {
        $phone = (string) $phone;

        return match (true) {
            str_starts_with($phone, '+') => preg_replace('/\D+/', '', $phone),
            str_starts_with($phone, '00') => substr(preg_replace('/\D+/', '', $phone), 2),
            default => '',
        };
    }

    private function format(Money $money): string
    {
        return MoneyFormatter::number($money).' '.MoneyFormatter::currencyLabel($money->getCurrency()->getCurrencyCode());
    }
}
