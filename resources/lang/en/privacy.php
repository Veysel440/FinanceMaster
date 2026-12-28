<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'metaTitle' => 'Privacy notice',
    'title' => 'Privacy notice',
    'updated' => 'Last updated: 27 December 2026',
    'intro' => 'FinanceMaster is an app for keeping your personal finance records. This notice explains which of your data we process and why, how long we keep it and how you can exercise your rights, under the Turkish Personal Data Protection Law No. 6698 (KVKK).',
    'back' => 'Go back',
    'toc' => 'On this page',
    'sections' => [
        'collect' => [
            'title' => 'What data do we process?',
            'items' => [
                'Account details: your name, email address, language and currency preferences. Your password is stored only as a one-way hash (bcrypt); nobody can see the password itself.',
                'Your optional profile photo.',
                'The financial records you enter: accounts, transactions, transfers, budgets, goals, categories, recurring payments, assets and debts you enter by hand, your gold and currency trades, your loans, the names and amounts you enter for people you lend to or borrow from (nothing is ever sent to them), bank balance checks, and the scenarios you try. From an import, only the transactions you confirm are saved permanently.',
                'If you turn on two-step verification: the encrypted verification key and hashes of your recovery codes.',
                'Security records: your open sessions (with IP address and browser details) and a history of changes to your account (what, when and from which IP address).',
                'Your in-app notifications (budget alerts, monthly summary).',
                'If you turn on push notifications in the phone app: your phone\'s notification address and type (iPhone or Android). It is deleted when you log out or turn the option off.',
            ],
        ],
        'purpose' => [
            'title' => 'Why do we process it?',
            'items' => [
                'To provide the service: storing your records and calculating your reports and budget alerts (KVKK art. 5/2-c, performance of a contract).',
                'To protect your account: limiting sign-in attempts, emailing you about sensitive changes and recording who changed what (KVKK art. 5/2-f, legitimate interest).',
                'Your data is never used for advertising, profiling or sold.',
            ],
        ],
        'retention' => [
            'title' => 'How long do we keep it?',
            'items' => [
                'Your account data: for as long as your account is open. Read notifications are deleted after :read days, unread ones after :unread days.',
                'Bank statements: a CSV file is read in memory only. While being read, Excel and PDF files are written to a temporary file on the server that only the app can access, and deleted as soon as reading ends; if the process is cut off unexpectedly, the leftover file is cleaned up within :temp minutes. The rows that were read wait on the server, encrypted, for at most 30 minutes until you confirm or give up.',
                'Bank SMS: the text is processed only while it is being read and is not stored on the server. An irreversible digest is kept so the same SMS is not recorded twice, and layout information without any text is kept to recognise similar messages.',
                'If you ask to delete your account there is a waiting period of :days days in which you can change your mind. After that, all of your records and your profile photo are permanently deleted.',
                'Server logs: API requests are kept for 14 days, sign-in and registration events for 30 days, error records for 30 days and financial records for 90 days, then deleted automatically. These records may contain your IP address, browser details, user number and, for sign-in events, your email address. Passwords, verification codes, tokens, SMS and statement contents, amounts and transaction descriptions are not written to the logs. These files stay until they expire even after your account is deleted.',
                'Backups: if backups are enabled, encrypted backups of the database and profile photos are kept for at most :months months. A deleted account may remain in backups during that time; if a backup is restored, that account is deleted again.',
                'Demo accounts and all of their data are deleted after 24 hours.',
            ],
        ],
        'sharing' => [
            'title' => 'Who do we share it with?',
            'items' => [
                'The email delivery service: only your email address and the content of emails sent to you (e.g. a password reset link).',
                'Password breach check (Have I Been Pwned): when you register or change your password, only the first 5 characters of its SHA-1 hash are sent. Your password, the full hash and your identity are never sent; the request cannot be linked to you.',
                'If you turn on push notifications, Expo and, depending on your phone, Apple or Google: your phone\'s notification address, the type of notification (e.g. budget exceeded) and its time. Amounts, accounts, categories and people\'s names are not sent.',
                'The hosting provider: the servers the app runs on.',
                'Exchange rate, gold and inflation data and the stock list are fetched from outside sources once for all users; these requests contain nothing about you.',
                'Competent authorities, where the law requires it.',
                'The pages contain no advertising, analytics or other third-party tracking code.',
            ],
        ],
        'cookies' => [
            'title' => 'Cookies and browser storage',
            'items' => [
                'Two cookies are needed for the app to work: the session cookie (not readable by JavaScript) and XSRF-TOKEN (stops other sites from sending requests on your behalf). Both expire after :session minutes without activity.',
                'There is one more cookie for each of two preferences you choose: language (locale) and hiding amounts (privacy). They are written only when you change them and are kept for one year.',
                'Your theme preference is stored only in your browser. When you are signed in, your language preference is also saved to your account.',
                'If you installed the app on your phone and sent it an SMS with "Share", the text waits in the browser storage on your own device (IndexedDB) until the page opens; it is deleted once read and not used if older than 10 minutes. Financial pages are not cached on your device.',
                'As there are no tracking or advertising cookies, no separate cookie consent is requested.',
            ],
        ],
        'security' => [
            'title' => 'How do we protect it?',
            'items' => [
                'Connections are encrypted with HTTPS; passwords are stored as hashes; optional two-step verification is available.',
                'In the phone app, your session is kept in the phone\'s secure storage and your financial records are not written to the phone. If you turn on the app lock, your phone checks your face or fingerprint; that information never reaches the app or us.',
                'Every user can access only their own records; this rule is checked on the server for every request.',
                'Backups are encrypted with a key that is not kept on the server; they cannot be read even if the server or the backup storage is compromised.',
            ],
        ],
        'rights' => [
            'title' => 'Your rights',
            'items' => [
                'Under KVKK art. 11 you have the right to learn whether your data is processed, request information, ask for it to be corrected or deleted, know the third parties it is transferred to, object, and claim compensation for damage.',
                'You can exercise most of these rights straight from the app: on the Profile page you can correct your details, download all of your data as a single JSON file and delete your account.',
                'For any request you cannot make in the app, write to the contact address below; you will receive an answer within 30 days at the latest.',
            ],
        ],
    ],
    'contact' => [
        'title' => 'Contact',
        'withEmail' => 'To reach the data controller:',
        'withoutEmail' => 'No separate contact address has been set for this installation. You can exercise your rights directly with the tools on the Profile page.',
    ],
    'link' => 'Privacy notice',
    'registerNote' => 'You can read how your personal data is processed in the <link>privacy notice</link>.',
];
