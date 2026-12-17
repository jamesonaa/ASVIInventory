<?php

namespace App\Http\Controllers;

use App\Services\NotificationFeed;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The bell's list and the per-module counts, fetched again every 15 s by public/js/asvi-bell.js. Read-only. */
class NotificationController extends Controller
{
    public function index(Request $request, NotificationFeed $feed): View
    {
        abort_unless(NotificationFeed::canSee($request->user()), 403);

        return view('layouts.partials.notifications-list', [
            'feed' => $feed->for($request->user()),
            'badges' => $feed->moduleBadges($request->user()),
        ]);
    }
}
