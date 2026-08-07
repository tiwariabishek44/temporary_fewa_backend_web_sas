<?php

namespace App\Livewire\Admin;

use App\Services\Messaging\SmsWalletService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SmsStatusIndicator extends Component
{
    public bool $loading = true;

    public bool $connected = false;

    public ?int $balancePoints = null;

    public bool $lowBalance = false;

    /** Called by wire:init after page render — non-blocking. */
    public function loadStatus(): void
    {
        $this->fetchBalance(false);
        $this->loading = false;
    }

    /** Called by wire:poll and manual click — silent background refresh. */
    public function refreshStatus(): void
    {
        $this->fetchBalance(true);
    }

    public function render(): View
    {
        return view('livewire.admin.sms-status-indicator');
    }

    private function fetchBalance(bool $fresh): void
    {
        $wallet = app(SmsWalletService::class);

        if (! $wallet->configured()) {
            $this->connected = false;
            $this->balancePoints = null;
            $this->lowBalance = false;

            return;
        }

        $balance = $wallet->balance($fresh);

        if ($balance === null) {
            $this->connected = false;
            $this->balancePoints = null;
            $this->lowBalance = false;

            return;
        }

        $this->connected = true;
        $this->balancePoints = $balance->balancePoints;
        $this->lowBalance = $balance->isLow();
    }
}
