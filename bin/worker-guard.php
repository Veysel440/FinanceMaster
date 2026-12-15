<?php

/*
 * Yalıtılmış alt sürecin ilk çalışan kodu (ADR 0031, auto_prepend_file).
 * IsolatedPhp bu dosyayı her alt süreçte, betikten önce çalıştırır. Sınırlar
 * çağıranın -d ile verdiği değerlerdir (get_cfg_var); kullanıcı verisi değildir.
 *
 * Çağıran süreç sınırları izler ve aşılınca alt süreci öldürür. Ama çağıran
 * kendisi ölürse (SIGKILL, bellek katili) alt süreç sahipsiz kalır; bu
 * dosyadaki sınırlar o durumda da çekirdek tarafından uygulanır:
 *
 * - RLIMIT_FSIZE: hiçbir dosya (stdout ve stderr dosyaları) sınırdan büyük
 *   yazılamaz; aşan yazma süreci SIGXFSZ ile öldürür.
 * - RLIMIT_CPU: CPU süresi sınırı; aşılınca SIGXCPU süreci öldürür.
 * - Alarm: gerçek süre sınırı; dolunca SIGALRM süreci öldürür (işleyici yok).
 *
 * Ayrıca php:// sarmalayıcısı kaldırılır: alt süreç çağırandan devraldığı
 * dosya tanıtıcılarını (veritabanı soketi, kilit dosyası) php://fd/N ile
 * açamaz. Çağıran bu tanıtıcıları zaten /dev/null'a bağlar (Linux); bu ikinci
 * kattır. stdin/stdout/stderr STDIN/STDOUT/STDERR sabitleriyle kullanılır.
 *
 * Gerekli işlev yoksa (Windows, geliştirme) ilgili sınır atlanır; open_basedir
 * istenmiş ama uygulanmamışsa süreç hiçbir şey yapmadan hata koduyla çıkar.
 */

(static function (): void {
    $limit = static fn (string $name): int => max(0, (int) get_cfg_var('financemaster.'.$name));

    if ($limit('require_basedir') === 1 && (string) ini_get('open_basedir') === '') {
        fwrite(STDERR, "worker-guard: open_basedir uygulanmadi\n");
        exit(70);
    }

    if (function_exists('posix_setrlimit')) {
        if (($bytes = $limit('max_file_bytes')) > 0) {
            posix_setrlimit(POSIX_RLIMIT_FSIZE, $bytes, $bytes);
        }
        if (($cpu = $limit('cpu_seconds')) > 0) {
            posix_setrlimit(POSIX_RLIMIT_CPU, $cpu, $cpu);
        }
    }
    if (function_exists('pcntl_alarm') && ($wall = $limit('wall_seconds')) > 0) {
        pcntl_alarm($wall);
    }

    if (in_array('php', stream_get_wrappers(), true)) {
        stream_wrapper_unregister('php');
    }
})();
