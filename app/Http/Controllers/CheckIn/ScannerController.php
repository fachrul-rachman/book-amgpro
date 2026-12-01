<?php

namespace App\Http\Controllers\CheckIn;

use App\Actions\CheckInBooking;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ScannerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('checkin/index');
    }

    /** One scan, one answer. The answer is sent only after the database change is committed. */
    public function scan(Request $request, CheckInBooking $checkIn): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200']]);

        return response()->json($checkIn->scan($data['token'], $request->user()), headers: ['Cache-Control' => 'no-store']);
    }
}
