<?php

namespace Tests\Feature\Web;

use App\Http\Requests\Sms\PreviewSmsRequest;
use App\Models\User;
use App\Services\Sms\SmsText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PWA (ADR 0021): adresler göreli, paylaşım yedeği oturuma dokunmaz, iki kopya sabit aynı. */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_manifest_uses_relative_urls_and_real_icons(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $urls = [$manifest['id'], $manifest['start_url'], $manifest['scope'], $manifest['share_target']['action'], ...array_column($manifest['icons'], 'src')];
        foreach ($urls as $url) {
            $this->assertDoesNotMatchRegularExpression('#^(/|[a-z]+:)#i', $url, 'Kök adres alt dizinde çalışmaz.');
        }
        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = (array) getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
        $this->assertSame('/'.$manifest['share_target']['action'], route('share.fallback', absolute: false));
    }

    public function test_pages_link_manifest(): void
    {
        $this->get('/login')->assertOk()->assertSee('<link rel="manifest" href="'.asset('manifest.webmanifest').'">', false);
    }

    public function test_share_fallback_ignores_body_and_never_touches_session(): void
    {
        $response = $this->post('/paylas', ['text' => 'gizli sms 482913']);

        $response->assertStatus(303)->assertRedirect(route('sms.index'));
        $this->assertStringNotContainsString('482913', $response->headers->get('Location').$response->getContent());
        // Çerez yazılsaydı başka bir site kullanıcının oturumunu düşürebilirdi.
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_worker_and_page_share_the_same_constants(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));
        $page = (string) file_get_contents(resource_path('js/share-inbox.js'));

        foreach (['DB' => 'SHARE_DB', 'STORE' => 'SHARE_STORE', 'KEY' => 'SHARE_KEY', 'MAX' => 'SHARE_MAX_CHARS'] as $a => $b) {
            $this->assertSame(1, preg_match("/^const {$a} = (.+);$/m", $worker, $x));
            $this->assertSame(1, preg_match("/^export const {$b} = (.+);$/m", $page, $y));
            $this->assertSame(trim($x[1], '"\''), trim($y[1], '"\''));
        }
        // Paylaşılan metin forma sığar; sunucu uzunluktan reddetmez.
        $this->assertStringContainsString('const MAX = '.PreviewSmsRequest::MAX_MESSAGES * (SmsText::MAX_LENGTH + 4).';', $worker);
        $this->assertStringNotContainsString('caches.', $worker);
    }

    public function test_sms_page_has_share_target_box(): void
    {
        $this->actingAs(User::factory()->create())->get('/sms?paylasim=1')->assertOk()
            ->assertSee('x-data="sharedSms"', false)->assertSee('x-ref="text"', false)->assertSee(__('sms.input.shared'));
    }
}
