<?php
/** An account e-mail. Inline styles: mail clients ignore style sheets.
 * @var string $subject @var string $greeting @var list<string> $paragraphs @var string $action @var string $url
 * @var string $footer @var string $siteUrl */
use function BlackBox\Server\e;
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($subject) ?></title></head>
<body style="margin:0;padding:0;background:#0d1117;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0d1117;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#151b24;border:1px solid #252d3a;border-radius:12px;font-family:'Segoe UI',Arial,sans-serif;color:#e6eaf0;">
            <tr><td style="padding:24px 28px 8px;font-size:28px;font-weight:700;letter-spacing:0;">BLACKBOX</td></tr>
            <tr><td style="padding:8px 28px;font-size:15px;line-height:1.5;">
                <p style="margin:0 0 12px;"><?= e($greeting) ?></p>
                <?php foreach ($paragraphs as $p): ?><p style="margin:0 0 12px;"><?= e($p) ?></p><?php endforeach; ?>
            </td></tr>
            <tr><td style="padding:8px 28px 16px;">
                <a href="<?= e($url) ?>" style="display:inline-block;background:#1fa597;color:#ffffff;font-weight:600;font-size:15px;text-decoration:none;padding:11px 20px;border-radius:8px;"><?= e($action) ?></a>
            </td></tr>
            <tr><td style="padding:0 28px 20px;font-size:12px;line-height:1.5;color:#8b95a7;">
                <?php if ($footer !== ''): ?><p style="margin:0 0 8px;"><?= e($footer) ?></p><?php endif; ?>
                <p style="margin:0;word-break:break-all;">Or open this link: <?= e($url) ?></p>
            </td></tr>
        </table>
        <p style="font-family:'Segoe UI',Arial,sans-serif;font-size:12px;color:#8b95a7;margin:12px 0 0;"><a href="<?= e($siteUrl) ?>" style="color:#8b95a7;"><?= e($siteUrl) ?></a></p>
    </td></tr>
</table>
</body>
</html>
