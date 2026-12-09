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
    }
}
