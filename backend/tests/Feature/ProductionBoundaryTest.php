<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

class ProductionBoundaryTest extends TestCase
{
    public function test_trusted_forwarded_boundary_preserves_client_ip_and_https_signed_urls(): void
    {
        Route::get('/_test/forwarded-boundary', function (Request $request): array {
            return [
                'client_ip' => $request->ip(),
                'secure' => $request->isSecure(),
                'signature_valid' => ! $request->has('signature') || $request->hasValidSignature(),
                'signed_url' => URL::temporarySignedRoute(
                    'test.forwarded-boundary',
                    now()->addMinutes(5),
                ),
            ];
        })->name('test.forwarded-boundary');
        app('router')->getRoutes()->refreshNameLookups();

        $headers = [
            'Host' => 'backend.internal',
            'X-Forwarded-For' => '203.0.113.42',
            'X-Forwarded-Host' => 'jobs.example.com',
            'X-Forwarded-Port' => '443',
            'X-Forwarded-Proto' => 'https',
        ];

        $response = $this->withServerVariables(['REMOTE_ADDR' => '172.20.0.10'])
            ->withHeaders($headers)
            ->getJson('/_test/forwarded-boundary')
            ->assertOk()
            ->assertJsonPath('client_ip', '203.0.113.42')
            ->assertJsonPath('secure', true);

        $signedUrl = (string) $response->json('signed_url');

        $this->assertStringStartsWith('https://jobs.example.com/_test/forwarded-boundary?', $signedUrl);

        $query = (string) parse_url($signedUrl, PHP_URL_QUERY);

        $this->withServerVariables(['REMOTE_ADDR' => '172.20.0.10'])
            ->withHeaders($headers)
            ->getJson('/_test/forwarded-boundary?'.$query)
            ->assertOk()
            ->assertJsonPath('signature_valid', true);
    }

    public function test_standard_smtp_transport_requires_tls_without_connecting_to_a_provider(): void
    {
        config()->set('mail.mailers.smtp', [
            'transport' => 'smtp',
            'scheme' => 'smtp',
            'host' => 'smtp.example.invalid',
            'port' => 587,
            'username' => 'example-user',
            'password' => 'example-password',
            'require_tls' => true,
            'timeout' => 1,
        ]);

        $manager = app(MailManager::class);
        $manager->purge('smtp');
        $transport = $manager->mailer('smtp')->getSymfonyTransport();

        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertTrue($transport->isTlsRequired());
    }
}
