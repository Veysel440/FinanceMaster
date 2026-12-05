<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\BackupCipher;
use Illuminate\Console\Command;

/**
 * Yedek şifreleme anahtar çifti üretir. Gizli anahtar ekrana hiç yazılmaz
 * (terminal geçmişine ya da günlüğe düşmesin diye); yalnızca sahibinin
 * okuyabildiği bir dosyaya yazılır.
 */
class GenerateBackupKey extends Command
{
    protected $signature = 'finance:backup:keygen
        {--output= : Gizli anahtarın yazılacağı dosya (var olan dosyanın üzerine yazılmaz)}';

    protected $description = 'Yedekler için şifreleme anahtar çifti üretir';

    public function handle(BackupCipher $cipher): int
    {
        $output = (string) $this->option('output');
        if ($output === '') {
            $this->error('--output ile gizli anahtarın yazılacağı dosyayı verin.');

            return self::FAILURE;
        }
        if (file_exists($output)) {
            $this->error("{$output} zaten var; üzerine yazılmaz.");

            return self::FAILURE;
        }

        $keys = $cipher->generateKeyPair();

        $handle = @fopen($output, 'x');
        if ($handle === false) {
            $this->error("{$output} oluşturulamadı.");

            return self::FAILURE;
        }
        // İzin, gizli anahtar yazılmadan önce daraltılır.
        @chmod($output, 0600);
        fwrite($handle, $keys['secret']."\n");
        fclose($handle);

        $this->info("Gizli anahtar yazıldı: {$output}");
        $this->line('Sunucunun ortam değişkenine şunu ekleyin:');
        $this->newLine();
        $this->line('BACKUP_PUBLIC_KEY='.$keys['public']);
        $this->newLine();
        $this->warn('Gizli anahtar dosyasını sunucudan çıkarın ve güvenli bir yerde (parola yöneticisi, şifreli disk) saklayın.');
        $this->warn('Bu dosya olmadan yedekler hiçbir şekilde açılamaz; kaybolursa yedekler de kaybolur.');
        $this->line('Anahtar kimliği: '.$cipher->keyId($keys['public']));

        return self::SUCCESS;
    }
}
