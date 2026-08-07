<?php

namespace App\Http\Controllers\Web\User;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class DownloadsController extends Controller
{
    public function __invoke(): View
    {
        return view('user.downloads.index');
    }
}
