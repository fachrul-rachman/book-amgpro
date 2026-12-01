<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BookingReport;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Three event-wide numbers (no filters): who signed up, what waits for a decision, who is already in. */
    public function __invoke(): Response
    {
        return Inertia::render('admin/dashboard', [
            // A closure, so the minute-by-minute refresh can ask for just this.
            'counts' => function () {
                $totals = (new BookingReport)->totals();

                return ['registrants' => $totals['registrants'], 'pending' => $totals['pending'], 'present' => $totals['present']];
            },
        ]);
    }
}
