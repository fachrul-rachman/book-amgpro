<?php

use App\Enums\DeliveryKind;
use App\Enums\DeliveryStatus;
use App\Jobs\SendNotification;
use App\Mail\BookingNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Services\NotificationSender;
use App\Services\Outbox;
use App\Services\TicketQr;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Exception\RfcComplianceException;

beforeEach(function () {
    fakeMail();
    completeEventDetails();
    config(['event.date' => 'Sabtu, 20 Desember 2026', 'event.location' => 'Hotel Uji, Jakarta', 'event.help_contact' => 'Hubungi panitia: 0812-0000-0000']);
});

function delivery(Booking $booking, DeliveryKind $kind = DeliveryKind::Approved, array $overrides = []): NotificationDelivery
{
    static $n = 0;

    return NotificationDelivery::create([
        'booking_id' => $booking->id, 'kind' => $kind, 'recipient' => $booking->email, 'status' => DeliveryStatus::Queued,
        'deduplication_key' => 'test:'.(++$n), ...$overrides,
    ]);
}

function send(NotificationDelivery $d): NotificationDelivery
{
    app(NotificationSender::class)->send($d);

    return $d->fresh();
}

/** The one email handed to the mail server. */
function sentMail(): BookingNotification
{
    expect(sentMails())->toHaveCount(1);

    return sentMails()->first();
}

describe('ticket email', function () {
    it('goes to the mail server with the QR attached, ticket identity in the text and event info', function () {
        $booking = createBooking('approved', ['full_name' => 'Budi Santoso', 'email' => 'budi@example.test', 'agency_code' => 'AZHR000123']);
        $token = app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);

        $result = send(delivery($booking));

        $mail = sentMail();
        expect($result->status)->toBe(DeliveryStatus::Accepted)->and($result->attempts)->toBe(1)->and($result->sent_at)->not->toBeNull();
        expect($mail->hasTo('budi@example.test'))->toBeTrue()->and($mail->subjectLine)->toBe('Tiket Anda untuk Acara Uji');
        expect($mail->files)->toHaveCount(1)->and($mail->files[0]['name'])->toBe('tiket-AZHR000123.png')->and($mail->files[0]['mime'])->toBe('image/png');
        expect(substr($mail->files[0]['data'], 0, 8))->toBe("\x89PNG\r\n\x1a\n");
        foreach (['Budi Santoso', 'AZHR000123', 'Early Bird 1', 'Sabtu, 20 Desember 2026', 'Hotel Uji, Jakarta', 'Hubungi panitia: 0812-0000-0000'] as $text) {
            expect($mail->htmlBody)->toContain($text)->and($mail->textBody)->toContain($text);
        }
        // The secret travels only inside the image, never as readable text.
        expect($mail->htmlBody)->not->toContain($token)->and($mail->textBody)->not->toContain($token);
    });

    it('builds a real MIME message: sender, HTML, plain-text alternative and the QR attachment', function () {
        // The real in-memory mailer (not the fake), so the whole message is built and can be inspected.
        $real = new MailManager(app());
        app()->instance(Factory::class, $real);
        $booking = createBooking('approved', ['agency_code' => 'AZHR000123']);

        $result = send(delivery($booking));

        $email = $real->mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        expect($email->getFrom()[0]->getAddress())->toBe('tiket@acara.test')->and($email->getFrom()[0]->getName())->toBe('Panitia Uji')
            ->and($email->getHtmlBody())->toContain('AZHR000123')->and($email->getTextBody())->toContain('AZHR000123')
            ->and($email->getAttachments())->toHaveCount(1)->and($email->getAttachments()[0]->getFilename())->toBe('tiket-AZHR000123.png')
            ->and($email->getAttachments()[0]->getMediaType().'/'.$email->getAttachments()[0]->getMediaSubtype())->toBe('image/png');
        expect($result->status)->toBe(DeliveryStatus::Accepted)->and($result->provider_message_id)->not->toBeNull();
    });

    it('says a resent ticket was already used when the person has checked in', function () {
        send(delivery(createBooking('checked_in'), DeliveryKind::Resend));

        expect(sentMail()->textBody)->toContain('sudah digunakan untuk check-in')->and(sentMail()->subjectLine)->toContain('dikirim ulang');
    });

    it('carries the reason in rejection and cancellation emails, escaped, without a QR', function (string $status, DeliveryKind $kind, string $reasonColumn) {
        $booking = createBooking($status, [$reasonColumn => '<b>Nominal</b> kurang']);

        send(delivery($booking, $kind));

        $mail = sentMail();
        expect($mail->htmlBody)->toContain('&lt;b&gt;Nominal&lt;/b&gt; kurang')->not->toContain('<b>Nominal</b>')->and($mail->files)->toBe([]);
        expect($mail->textBody)->toContain('Nominal');
    })->with([
        'rejected' => ['rejected', DeliveryKind::Rejected, 'rejection_reason'],
        'cancelled' => ['cancelled', DeliveryKind::Cancelled, 'cancellation_reason'],
    ]);

    it('tells a rejected person they may register again, and never promises a refund', function () {
        send(delivery(createBooking('rejected'), DeliveryKind::Rejected));

        expect(sentMail()->textBody)->toContain('mendaftar kembali')->not->toContain('refund')->not->toContain('dikembalikan');
    });

    it('uses the address recorded at the transition, not a later correction', function () {
        $booking = createBooking('rejected', ['email' => 'lama@example.test']);
        $d = delivery($booking, DeliveryKind::Rejected);
        Booking::whereKey($booking->id)->update(['email' => 'baru@example.test']);

        send($d);

        expect(sentMail()->hasTo('lama@example.test'))->toBeTrue()->and(sentMail()->hasTo('baru@example.test'))->toBeFalse();
    });
});

describe('outcomes', function () {
    it('marks a permanent SMTP refusal (5xx) as failed at once, without retrying', function (int $code) {
        failMail(new TransportException('Mailbox unavailable', $code));

        $result = send(delivery(createBooking('approved')));

        expect($result->status)->toBe(DeliveryStatus::Failed)->and($result->last_error_code)->toBe("smtp_{$code}")->and($result->attempts)->toBe(1);
    })->with([550, 554, 535]);

    it('marks an unusable address as failed at once', function () {
        failMail(new RfcComplianceException('Address is not valid'));

        $result = send(delivery(createBooking('approved')));

        expect($result->status)->toBe(DeliveryStatus::Failed)->and($result->last_error_code)->toBe('invalid_address');
    });

    it('retries "try again later" replies (4xx), then gives up as failed', function (int $code) {
        failMail(new TransportException('Try again later', $code));
        $d = delivery(createBooking('approved'));

        $d = send($d);
        expect($d->status)->toBe(DeliveryStatus::Queued)->and($d->attempts)->toBe(1)->and($d->last_error_code)->toBe("smtp_{$code}");
        $d = send($d);
        expect($d->status)->toBe(DeliveryStatus::Queued)->and($d->attempts)->toBe(2);
        $d = send($d);
        expect($d->status)->toBe(DeliveryStatus::Failed)->and($d->attempts)->toBe(3);
    })->with([421, 451, 452]);

    it('calls repeated silence "unknown", because the server may have accepted the message', function () {
        failMail(new TransportException('Connection timed out'));
        $d = delivery(createBooking('approved'));

        $d = send(send($d));
        expect($d->status)->toBe(DeliveryStatus::Queued)->and($d->last_error_code)->toBe('timeout');

        $d = send($d);
        expect($d->status)->toBe(DeliveryStatus::Unknown)->and($d->attempts)->toBe(3);
    });

    it('can recover after a temporary problem', function () {
        $d = delivery(createBooking('approved'));
        failMail(new TransportException('Try again later', 451));
        $d = send($d);

        fakeMail();
        $d = send($d);

        expect($d->status)->toBe(DeliveryStatus::Accepted)->and($d->attempts)->toBe(2);
    });

    it('fails clearly, without trying anything, when email is not configured', function (array $config) {
        config($config);

        $result = send(delivery(createBooking('approved')));

        expect($result->status)->toBe(DeliveryStatus::Failed)->and($result->last_error_code)->toBe('not_configured');
        Mail::assertNothingSent();
    })->with([
        'mailer is "log"' => [['mail.default' => 'log']],
        'smtp without a host' => [['mail.default' => 'smtp', 'mail.mailers.smtp.host' => null]],
        'no sender address' => [['mail.from.address' => null]],
    ]);

    it('does not send a ticket for a booking that is no longer valid', function (string $status, DeliveryKind $kind) {
        $result = send(delivery(createBooking($status), $kind));

        expect($result->status)->toBe(DeliveryStatus::Suppressed);
        Mail::assertNothingSent();
    })->with([
        'approval, then cancelled' => ['cancelled', DeliveryKind::Approved],
        'approval, then rejected' => ['rejected', DeliveryKind::Approved],
        'resend, but not approved' => ['pending', DeliveryKind::Resend],
    ]);

    it('sends rejection and cancellation notices regardless of later state', function () {
        send(delivery(createBooking('cancelled'), DeliveryKind::Cancelled));

        Mail::assertSentCount(1);
    });

    it('never sends a delivery twice', function () {
        $d = send(delivery(createBooking('approved')));

        send($d);
        send($d->fresh());

        Mail::assertSentCount(1);
    });

    it('logs failures without the address, the message or the QR', function () {
        failMail(new TransportException('Try again later', 451));
        Log::spy();
        $booking = createBooking('approved', ['email' => 'rahasia@example.test']);

        send(delivery($booking));

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Email not accepted' && array_keys($context) === ['delivery', 'attempt', 'code']);
    });
});

describe('the job and the scheduler safety net', function () {
    it('keeps notification jobs out of the generic database queue', function () {
        config(['queue.default' => 'database']);
        $queue = Queue::connection('database');

        SendNotification::dispatch(delivery(createBooking('approved'))->id);

        expect($queue->size())->toBe(1)->and($queue->size('default'))->toBe(0);
    });

    it('the job sends its delivery', function () {
        $d = delivery(createBooking('approved'));

        (new SendNotification($d->id))->handle(app(NotificationSender::class));

        expect($d->fresh()->status)->toBe(DeliveryStatus::Accepted);
    });

    it('the job ignores a delivery that no longer exists', function () {
        (new SendNotification(999999))->handle(app(NotificationSender::class));

        Mail::assertNothingSent();
    });

    it('re-queues only deliveries whose job was lost or whose retry is due', function () {
        Queue::fake();
        $booking = createBooking('approved');
        $make = fn (array $values) => delivery($booking, DeliveryKind::Approved, $values);
        $age = fn (NotificationDelivery $d, int $seconds) => NotificationDelivery::whereKey($d->id)->update(['updated_at' => now()->subSeconds($seconds)]);

        $fresh = $make([]);
        $lost = $make([]);
        $age($lost, 120);
        $retryTooSoon = $make(['attempts' => 1]);
        $age($retryTooSoon, 30);
        $retryDue = $make(['attempts' => 1]);
        $age($retryDue, 90);
        $lateTooSoon = $make(['attempts' => 2]);
        $age($lateTooSoon, 200);
        $lateDue = $make(['attempts' => 2]);
        $age($lateDue, 400);
        $settled = $make(['status' => DeliveryStatus::Accepted]);
        $age($settled, 9999);

        Artisan::call('notifications:dispatch-pending');

        $queued = collect(Queue::pushed(SendNotification::class))->map(fn ($job) => $job->deliveryId)->sort()->values()->all();
        expect($queued)->toBe(collect([$lost, $retryDue, $lateDue])->pluck('id')->sort()->values()->all());
    });

    it('keeps one database job while it waits or runs and replaces it if lost', function () {
        config(['queue.default' => 'database']);
        $queue = Queue::connection();
        $d = delivery(createBooking('approved'), overrides: ['updated_at' => now()->subMinutes(20)]);
        // Use the original dispatch path to cover jobs already waiting at upgrade time.
        SendNotification::dispatch($d->id);

        Artisan::call('notifications:dispatch-pending');
        expect($queue->size())->toBe(1)->and(Artisan::output())->toContain('Diantrekan: 0');
        expect(app(Outbox::class)->dispatch($d->id))->toBeFalse();

        $processing = $queue->pop();
        Artisan::call('notifications:dispatch-pending');
        expect($queue->size())->toBe(1)->and(Artisan::output())->toContain('Diantrekan: 0');

        $processing->delete();
        Artisan::call('notifications:dispatch-pending');
        expect($queue->size())->toBe(1)->and(Artisan::output())->toContain('Diantrekan: 1');
        Artisan::call('notifications:dispatch-pending');
        expect($queue->size())->toBe(1)->and(Artisan::output())->toContain('Diantrekan: 0');
    });

    it('schedules a fresh database job after a temporary failure and its back-off', function () {
        config(['queue.default' => 'database']);
        $queue = Queue::connection();
        $d = delivery(createBooking('approved'));
        expect(app(Outbox::class)->dispatch($d->id))->toBeTrue();
        failMail(new TransportException('Try again later', 451));
        $queue->pop()->fire();

        expect($queue->size())->toBe(0)->and($d->fresh()->attempts)->toBe(1);
        Artisan::call('notifications:dispatch-pending');
        expect($queue->size())->toBe(0);

        NotificationDelivery::whereKey($d->id)->update(['updated_at' => now()->subSeconds(61)]);
        Artisan::call('notifications:dispatch-pending');
        expect($queue->size())->toBe(1);

        fakeMail();
        $queue->pop()->fire();
        expect($queue->size())->toBe(0)->and($d->fresh()->status)->toBe(DeliveryStatus::Accepted)
            ->and($d->fresh()->attempts)->toBe(2);
    });

    it('recovers missing jobs even when the oldest 200 deliveries already have a job', function () {
        config(['queue.default' => 'database']);
        $queue = Queue::connection();
        $booking = createBooking('approved');
        $waiting = [];
        for ($i = 0; $i < 200; $i++) {
            $d = delivery($booking, overrides: ['updated_at' => now()->subMinutes(20)]);
            $waiting[] = new SendNotification($d->id);
        }
        $queue->bulk($waiting);
        delivery($booking, overrides: ['updated_at' => now()->subMinutes(10)]);

        Artisan::call('notifications:dispatch-pending');

        expect($queue->size())->toBe(201)->and(Artisan::output())->toContain('Diantrekan: 1');
    });

    it('is on the scheduler, every minute', function () {
        Artisan::call('schedule:list');

        expect(Artisan::output())->toContain('notifications:dispatch-pending')->toContain('* * * * *');
    });
});
