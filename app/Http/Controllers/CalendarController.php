<?php

namespace App\Http\Controllers;

use App\Services\Calendar\OperationsCalendar;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Operations Calendar on its own page. */
class CalendarController extends Controller
{
    public function index(Request $request, OperationsCalendar $calendar): View
    {
        return view('calendar.index', $calendar->forMonth($request->string('month')->toString(), $request->user()));
    }
}
