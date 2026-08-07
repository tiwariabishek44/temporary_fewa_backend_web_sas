<?php

namespace App\Http\Controllers\Web\User;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class NotificationsController extends Controller
{
    public function __invoke(): View
    {
        return view('user.notifications.index');
    }
}
