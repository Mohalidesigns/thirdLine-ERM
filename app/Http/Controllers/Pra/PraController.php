<?php

namespace App\Http\Controllers\Pra;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/** Base for PRA controllers: every action authorises against a policy ability (ADR 0032 D6.3). */
abstract class PraController extends Controller
{
    use AuthorizesRequests;
}
