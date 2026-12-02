<?php

namespace App\Http\Controllers\Admin;

use App\Actions\UpdateEventSettings;
use App\Enums\TicketCode;
use App\Exceptions\InvalidImage;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Models\EventSetting;
use App\Models\TicketType;
use App\Support\ImageSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    private const INPUT_FORMAT = 'Y-m-d\TH:i';

    public function edit(): Response
    {
        $settings = EventSetting::current();
        // The free ticket has no schedule or price to edit.
        $types = TicketType::query()->where('code', '!=', TicketCode::Free->value)->orderBy('id')->get();

        return Inertia::render('admin/settings', [
            'settings' => [
                'event_name' => $settings->event_name,
                'bank_name' => $settings->bank_name,
                'bank_account_number' => $settings->bank_account_number,
                'bank_account_holder' => $settings->bank_account_holder,
                'banner_url' => BannerController::url($settings),
            ],
            'phases' => $types->map(fn (TicketType $t) => [
                'code' => $t->code->value,
                'label' => $t->code->label(),
                'starts_at' => $this->toInput($t->starts_at),
                'ends_at' => $this->toInput($t->ends_at),
                'price_idr' => $t->price_idr,
            ])->values(),
            'timezone_label' => 'WIB (Asia/Jakarta)',
        ]);
    }

    public function update(UpdateSettingsRequest $request, UpdateEventSettings $update): RedirectResponse
    {
        $banner = null;

        if ($request->hasFile('banner')) {
            try {
                $banner = ImageSanitizer::sanitize($request->file('banner')->getRealPath(), [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP]);
            } catch (InvalidImage $e) {
                throw ValidationException::withMessages(['banner' => $e->getMessage()]);
            }
        }

        $update->handle($request->details(), $request->phases(), $banner);

        return back()->with('status', 'Pengaturan disimpan.');
    }

    private function toInput(?\DateTimeInterface $utc): string
    {
        return $utc === null
            ? ''
            : CarbonImmutable::instance($utc)->setTimezone(config('event.timezone'))->format(self::INPUT_FORMAT);
    }
}
