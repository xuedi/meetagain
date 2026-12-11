<?php declare(strict_types=1);

use App\Controller\SecurityController;
use App\Controller\SupportController;
use App\Controller\TownHallController;

return [
    SecurityController::class . '::verifyUserEmail' => [
        'route' => 'app_register_confirm_email',
        'reason' => 'Email-link account activation. 256-bit token (bin2hex(random_bytes(32))), 24h TTL via regcodeExpiresAt, single-use (setRegcode(null) on success), entity-bound. See architecture/security/get-routes.md exception #1.',
    ],
    SupportController::class . '::verifyEmail' => [
        'route' => 'app_support_email_verify',
        'reason' => 'Email-link address confirmation for support-thread notifications. 256-bit token (bin2hex(random_bytes(32))), 24h TTL via emailVerifyExpiresAt, single-use (token nulled on success), entity-bound, unique index. Activation-style, so no confirm interstitial. See architecture/security/get-routes.md exception #1.',
    ],
    TownHallController::class . '::unsubscribeByMail' => [
        'route' => 'app_townhall_forum_unsubscribe',
        'reason' => 'One-click unsubscribe link in the forum reply mail. HMAC-SHA256 over user and topic id with kernel.secret (256 bits), entity-bound to one member and one topic, consumed on use: the first click stores the unsubscribe and every later click changes nothing. Soft mutation, so no confirm interstitial. See architecture/security/get-routes.md exception #1.',
    ],
];
