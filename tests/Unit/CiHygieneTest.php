<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * CI ve dağıtım dosyalarının tedarik zinciri kuralları (ADR 0023). Yeni bir
 * eylem ya da imaj etiketle eklenirse bu test kırmızıya döner.
 */
class CiHygieneTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array<string, string> dosya => içerik */
    private static function workflows(): array
    {
        $files = [];
        foreach (glob(self::root().'/.github/workflows/*.y*ml') ?: [] as $path) {
            $files[basename($path)] = (string) file_get_contents($path);
        }

        return $files;
    }

    public function test_every_action_is_pinned_to_a_commit(): void
    {
        $this->assertNotEmpty(self::workflows());
        foreach (self::workflows() as $file => $yaml) {
            preg_match_all('/^\s*-?\s*uses:\s*(\S+)/m', $yaml, $uses);
            foreach ($uses[1] as $action) {
                $this->assertMatchesRegularExpression('/^[\w.-]+\/[\w.\/-]+@[0-9a-f]{40}$/', $action, "{$file}: {$action} bir commit SHA'sına sabitlenmeli.");
            }
        }
    }

    public function test_every_job_has_a_time_limit(): void
    {
        foreach (self::workflows() as $file => $yaml) {
            $jobs = preg_split('/^  (?=[a-z][\w-]*:\s*$)/m', (string) substr($yaml, (int) strpos($yaml, "\njobs:")));
            array_shift($jobs);
            $this->assertNotEmpty($jobs, "{$file}: iş bulunamadı.");
            foreach ($jobs as $job) {
                $name = strtok($job, ':');
                $this->assertMatchesRegularExpression('/^    timeout-minutes:\s*\d+/m', $job, "{$file}: {$name} işinin süre sınırı yok (varsayılan 6 saat).");
            }
        }
    }

    public function test_master_runs_are_never_cancelled(): void
    {
        $ci = self::workflows()['ci.yml'] ?? '';
        $this->assertStringContainsString("cancel-in-progress: \${{ github.event_name == 'pull_request' }}", $ci);
        $this->assertStringContainsString('schedule:', $ci, 'Haftalık çalıştırma: bağımlılık açıkları kod değişmeden de görünsün.');
    }

    public function test_base_images_are_pinned_to_a_digest(): void
    {
        $sources = [
            'docker/app/Dockerfile' => '/^ARG \w+_IMAGE=(\S+)/m',
            'finance-master-frontend/Dockerfile' => '/^ARG \w+_IMAGE=(\S+)/m',
            'compose.yaml' => '/^\s+image:\s*(\S+)/m',
            'compose.public.yaml' => '/^\s+image:\s*(\S+)/m',
            'compose.next.yaml' => '/^\s+image:\s*(\S+)/m',
            '.github/workflows/ci.yml' => '/^\s+image:\s*(\S+)/m',
        ];

        foreach ($sources as $file => $pattern) {
            preg_match_all($pattern, (string) file_get_contents(self::root().'/'.$file), $images);
            $this->assertNotEmpty($images[1], "{$file}: imaj bulunamadı.");
            foreach ($images[1] as $image) {
                // Bu depoda derlenen imajlar (financemaster-*) özet taşımaz.
                if (str_starts_with($image, 'financemaster-')) {
                    continue;
                }
                $this->assertMatchesRegularExpression('/@sha256:[0-9a-f]{64}$/', $image, "{$file}: {$image} özetle sabitlenmeli.");
            }
        }
    }

    public function test_dependabot_watches_every_ecosystem(): void
    {
        $config = (string) file_get_contents(self::root().'/.github/dependabot.yml');
        foreach (['composer', 'npm', 'github-actions', 'docker', 'docker-compose'] as $ecosystem) {
            $this->assertMatchesRegularExpression('/package-ecosystem:\s*'.preg_quote($ecosystem, '/').'\s*$/m', $config, "Dependabot {$ecosystem} izlemiyor.");
        }

        // MySQL üretimle aynı sürümde kalır: yalnızca yama güncellemesi önerilir.
        $this->assertMatchesRegularExpression(
            "/- dependency-name: mysql\s+update-types: \['version-update:semver-major', 'version-update:semver-minor'\]/",
            $config,
            'Dependabot MySQL ana sürümünü önermemeli.',
        );
        // TypeScript'in ana sürümü typescript-eslint desteklemeden kurulamaz.
        $this->assertMatchesRegularExpression(
            "/- dependency-name: typescript\s+update-types: \['version-update:semver-major'\]/",
            $config,
            'Dependabot TypeScript ana sürümünü önermemeli.',
        );
        // @types/node çalışan Node sürümünü izler; ana sürüm Node ile birlikte değişir.
        $this->assertMatchesRegularExpression(
            "/- dependency-name: '@types\/node'\s+update-types: \['version-update:semver-major'\]/",
            $config,
            'Dependabot @types/node ana sürümünü önermemeli.',
        );
        // İki arayüzün npm paketleri ayrı kilit dosyalarındadır; ikisi de izlenir.
        foreach (['/', '/finance-master-frontend'] as $directory) {
            $this->assertMatchesRegularExpression('/package-ecosystem:\s*npm\s+directory:\s*'.preg_quote($directory, '/').'\s*$/m', $config, "Dependabot {$directory} npm paketlerini izlemiyor.");
        }
    }

    /** `COPY --from=imaj:etiket` ve `FROM imaj:etiket` ARG denetimini atlatmasın. */
    public function test_dockerfiles_use_only_pinned_stages(): void
    {
        foreach (['docker/app/Dockerfile', 'finance-master-frontend/Dockerfile'] as $file) {
            $dockerfile = (string) file_get_contents(self::root().'/'.$file);
            preg_match_all('/^FROM (\S+) AS (\S+)/m', $dockerfile, $stages);
            $this->assertNotEmpty($stages[2]);
            preg_match_all('/^FROM (\S+)/m', $dockerfile, $bases);
            foreach ($bases[1] as $base) {
                $this->assertTrue(in_array($base, $stages[2], true) || preg_match('/^\$\{\w+_IMAGE\}$/', $base) === 1, "{$file}: FROM {$base} özetle sabitlenmiş bir ARG kullanmalı.");
            }
            preg_match_all('/--from=(\S+)/', $dockerfile, $sources);
            foreach ($sources[1] as $source) {
                $this->assertContains($source, $stages[2], "{$file}: --from={$source} bu dosyadaki bir aşama olmalı.");
            }
        }
    }

    /** ADR 0044: varsayılan yığın Blade arayüzünü sunar, Next.js ayrı katmandadır. */
    public function test_default_stack_serves_blade_and_next_is_an_overlay(): void
    {
        foreach (['compose.yaml', 'compose.public.yaml', 'compose.small.yaml'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/^  web:\s*$/m', (string) file_get_contents(self::root().'/'.$file), "{$file}: `web` hizmeti yalnızca compose.next.yaml'da tanımlanır; burada olursa Next.js'siz kurulum açılmaz.");
        }
        $this->assertMatchesRegularExpression('/^  web:\s*$/m', (string) file_get_contents(self::root().'/compose.next.yaml'));
        $this->assertStringNotContainsString('reverse_proxy', (string) file_get_contents(self::root().'/docker/app/Caddyfile'));
        $this->assertStringContainsString('COPY --from=assets /app/public/build public/build', (string) file_get_contents(self::root().'/docker/app/Dockerfile'));
        $this->assertStringContainsString('duman-testi.sh http://localhost:8080 blade', self::workflows()['ci.yml'] ?? '');
    }

    /** Adresteki belirteç, e-posta ve arama metni web sunucusu günlüğüne düşmez. */
    public function test_web_server_logs_drop_query_values_and_headers(): void
    {
        $filter = '/^\(gunluk\) \{\s+format filter \{\s+wrap json\s+fields \{\s+request>uri regexp \\\\\?\.\* ""\s+request>headers delete\s+resp_headers delete\s+\}/m';
        foreach (['docker/app/ortak.caddy', 'docker/tls/Caddyfile'] as $file) {
            $this->assertMatchesRegularExpression($filter, (string) file_get_contents(self::root().'/'.$file), "{$file}: günlük süzgeci eksik.");
        }
        // Hem erişim hem hata günlüğü (genel ayar) süzülür; süzgeçsiz log bloğu kalmaz.
        foreach (['docker/app/ortak.caddy' => 1, 'docker/app/Caddyfile' => 1, 'docker/app/Caddyfile.next' => 1, 'docker/tls/Caddyfile' => 2] as $file => $expected) {
            $caddy = (string) file_get_contents(self::root().'/'.$file);
            $this->assertSame($expected, preg_match_all('/^\s*log \{/m', $caddy), $file);
            $this->assertSame($expected, preg_match_all('/^\s*log \{\s+(?:output stdout\s+)?import gunluk\s+\}/m', $caddy), "{$file}: süzgeçsiz log bloğu var.");
        }
    }

    /** php_server, public altındaki her .php dosyasını çalıştırır; yalnızca index.php çalışmalı. */
    public function test_only_the_front_controller_runs_php(): void
    {
        foreach (['docker/app/ortak.caddy', 'docker/app/Caddyfile', 'docker/app/Caddyfile.next'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/^\s*php_server\b/m', (string) file_get_contents(self::root().'/'.$file), $file);
        }
        $this->assertMatchesRegularExpression('/^\(laravel\) \{\s+rewrite \* \/index\.php\s+php\s+\}/m', (string) file_get_contents(self::root().'/docker/app/ortak.caddy'));
    }
}
