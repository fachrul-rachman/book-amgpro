<?php

function publicFile(string $path): string
{
    return base_path('public/'.ltrim($path, '/'));
}

describe('the installable app', function () {
    it('has a valid manifest: standalone, Indonesian, starting at the scanner, with proper icons', function () {
        $manifest = json_decode(file_get_contents(publicFile('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        expect($manifest)->toMatchArray(['display' => 'standalone', 'start_url' => '/checkin', 'scope' => '/', 'lang' => 'id'])
            ->and($manifest['name'])->not->toBeEmpty()->and($manifest['short_name'])->not->toBeEmpty()
            ->and($manifest['theme_color'])->toMatch('/^#[0-9a-f]{6}$/i')->and($manifest['background_color'])->toMatch('/^#[0-9a-f]{6}$/i');

        $sizes = collect($manifest['icons'])->map(fn ($i) => $i['sizes'].' '.$i['purpose'])->all();
        expect($sizes)->toContain('192x192 any')->toContain('512x512 any')->toContain('512x512 maskable');

        foreach ($manifest['icons'] as $icon) {
            [$width, $height, $type] = getimagesize(publicFile($icon['src']));
            expect("{$width}x{$height}")->toBe($icon['sizes'])->and($type)->toBe(IMAGETYPE_PNG);
        }
    });

    it('is linked from every page, with a theme colour and icons', function () {
        $html = $this->get('/login')->assertOk()->getContent();

        expect($html)->toContain('rel="manifest" href="/manifest.webmanifest"')->toContain('name="theme-color"')
            ->toContain('rel="apple-touch-icon"')->toContain('href="/favicon.svg"');
        expect(file_exists(publicFile('apple-touch-icon.png')))->toBeTrue()->and(file_exists(publicFile('favicon.svg')))->toBeTrue();
    });

    it('has an offline page with nothing private or active in it', function () {
        $html = file_get_contents(publicFile('offline.html'));

        expect($html)->toContain('lang="id"')->toContain('Tidak ada koneksi')
            ->not->toContain('<script src')->not->toContain('<?php')->not->toContain('@csrf')->not->toContain('http://')->not->toContain('https://');
    });

    it('ships the service worker at the site root, so it can control every page', function () {
        expect(file_exists(publicFile('sw.js')))->toBeTrue();
        // The worker's behaviour itself is tested in tests/js/sw.test.mjs (npm run test:js).
        expect(file_get_contents(base_path('resources/js/app.tsx')))->toContain("register('/sw.js')")->toContain('import.meta.env.PROD');
    });

    it('serves the worker without caching it, so updates reach the devices', function () {
        expect(file_get_contents(base_path('docker/nginx.conf')))->toMatch('/location = \/sw\.js \{[^}]*Cache-Control "no-cache"/s');
    });
});

describe('brand assets', function () {
    it('ships a web-sized logo (the 7 MB original stays in docs/) and the public pages use it', function () {
        $path = publicFile('brand/logo-hero.webp');

        expect(file_exists($path))->toBeTrue()->and(filesize($path))->toBeLessThan(300 * 1024);
        [$width, $height, $type] = getimagesize($path);
        expect([$width, $type])->toBe([800, IMAGETYPE_WEBP])
            ->and(file_get_contents(base_path('resources/js/layouts/public-layout.tsx')))->toContain('/brand/logo-hero.webp')->toContain("width={{$width}}")->toContain("height={{$height}}");
    });

    it('has the same theme colour in the manifest and in the page head', function () {
        $manifest = json_decode(file_get_contents(publicFile('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->get('/login')->assertSee('name="theme-color" content="'.$manifest['theme_color'].'"', false);
    });
});

describe('spoken feedback', function () {
    it('has a bundled recording for every outcome the door can show', function (string $name) {
        $path = publicFile("audio/{$name}.wav");

        expect(file_exists($path))->toBeTrue()->and(filesize($path))->toBeGreaterThan(5000);
        $header = file_get_contents($path, length: 12);
        expect(substr($header, 0, 4))->toBe('RIFF')->and(substr($header, 8, 4))->toBe('WAVE');
    })->with(['berhasil', 'digunakan', 'tidak-valid', 'tidak-berlaku', 'hubungi-petugas']);

    it('matches the sounds the scanner page asks for', function () {
        $code = file_get_contents(base_path('resources/js/lib/checkin.ts')).file_get_contents(base_path('resources/js/lib/audio.ts'));

        foreach (['berhasil', 'digunakan', 'tidak-valid', 'tidak-berlaku', 'hubungi-petugas'] as $name) {
            expect($code)->toContain("'{$name}'");
        }
    });
});
