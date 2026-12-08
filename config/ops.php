<?php

return [
    /*
    | Zamanlanmış görev, kuyruk işi ya da yedek sorunu olduğunda haber
    | verilecek adres. Boşsa yalnızca error_log günlüğüne yazılır. Eski
    | kurulumlarla uyum için BACKUP_ALERT_EMAIL de okunur.
    */
    'alert_email' => env('OPS_ALERT_EMAIL', env('BACKUP_ALERT_EMAIL')),

    /* Aynı konuda iki uyarı arasında en az bu kadar dakika geçer. */
    'alert_throttle_minutes' => (int) env('OPS_ALERT_THROTTLE_MINUTES', 60),

    /*
    | Zamanlanmış görev, gelmesi gereken çalıştırmadan bu kadar dakika sonra
    | hâlâ başarıyla bitmemişse "gecikmiş" sayılır (finance:ops:check).
    */
    'task_grace_minutes' => (int) env('OPS_TASK_GRACE_MINUTES', 15),

    /* Uyarısı bu kadar dakikadır "bekliyor" durumunda kalan bütçe uyarısı takılmış sayılır. */
    'stuck_alert_minutes' => (int) env('OPS_STUCK_ALERT_MINUTES', 30),
];
