<?php
// МАД – најава за членови: поставки
// Оваа датотека не се отвора од прелистувач (lib/.htaccess го забранува пристапот).

return [
    // Папка со базата и фотографиите – НАДВОР од public_html, за да не може да се преземе преку веб.
    'data_dir'   => getenv('MAD_DATA_DIR') ?: dirname(__DIR__, 3) . '/mad-clenovi-data',

    // Целосна адреса на страницата за членови (за линковите во е-поштата).
    'base_url'   => getenv('MAD_BASE_URL') ?: 'https://mad.org.mk/clenovi',

    // Испраќач на пораките.
    'mail_from'      => 'mad.org.mk@gmail.com',
    'mail_from_name' => 'Македонско археолошко друштво',
    'mail_reply_to'  => 'mad.org.mk@gmail.com',
    // 'smtp' = преку Gmail (препорачано); 'mail' = PHP mail() преку серверот;
    // 'log' = не праќа, само запишува во data_dir/mail.log (за тестирање)
    'mail_mode'  => getenv('MAD_MAIL_MODE') ?: 'smtp',

    // Gmail: потребна е „лозинка за апликација“ (App password) од профилот mad.org.mk@gmail.com:
    // Google сметка → Безбедност → Потврда во 2 чекори (вклучена) → Лозинки за апликации.
    // Ја внесувате сами тука (16 букви, без празни места). НЕ е обичната лозинка на Gmail.
    'smtp_host'   => getenv('MAD_SMTP_HOST') ?: 'smtp.gmail.com',
    'smtp_port'   => (int)(getenv('MAD_SMTP_PORT') ?: 465),
    'smtp_secure' => getenv('MAD_SMTP_SECURE') ?: 'ssl',   // ssl (465) или tls (587)
    'smtp_user'   => getenv('MAD_SMTP_USER') ?: 'mad.org.mk@gmail.com',
    // Лозинката за апликација се внесува при поставувањето (setup.php) и се чува во
    // data_dir/secrets.php – надвор од public_html. Може и тука, ако така сакате.
    'smtp_pass'   => getenv('MAD_SMTP_PASS') ?: '',

    // Членарина
    'fee_default'   => 1000,   // МКД
    'fee_currency'  => 'МКД',

    // setup.php работи само додека ова е true и додека нема ниту еден администратор.
    'setup_enabled' => false,

    // Безбедност
    'session_name'        => 'mad_clen',
    'invite_hours'        => 168,  // поканата важи 7 дена
    'reset_minutes'       => 60,   // линкот за нова лозинка важи 1 час
    'max_failed_logins'   => 6,    // по е-пошта/IP во 15 минути
    'min_password_length' => 10,
];
