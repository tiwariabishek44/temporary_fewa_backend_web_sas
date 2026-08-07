<?php

namespace App\Events;

use App\Models\PressRelease;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PressReleasePublished
{
    use Dispatchable, SerializesModels;

    public function __construct(public PressRelease $pressRelease) {}
}
