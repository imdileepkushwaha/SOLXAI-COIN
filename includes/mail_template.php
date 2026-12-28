<?php
/**
 * Branded member email layout: logo header, message body, contact footer.
 */

function mail_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function mail_company_name(): string
{
    $name = trim((string) setting('company_name', 'Yuvan Crypto Trading'));
    return $name !== '' ? $name : 'Yuvan Crypto Trading';
}

function mail_site_url(): string
{
    if (function_exists('app_trusted_url')) {
        $base = app_trusted_url();
        if ($base !== '') {
            return $base;
        }
    }
    return defined('APP_URL') ? rtrim((string) APP_URL, '/') : '';
}

/** @return array{email:string,phone:string,alt_phone:string,whatsapp:string,address:string,person:string} */
function mail_contact_details(): array
{
    $email = trim((string) setting('contact_email', ''));
    if ($email === '') {
        $email = trim((string) setting('support_email', ''));
    }
    $address = trim(implode(', ', array_filter([
        trim((string) setting('contact_address', '')),
        trim((string) setting('contact_city', '')),
        trim((string) setting('contact_state', '')),
        trim((string) setting('contact_pincode', '')),
        trim((string) setting('contact_country', '')),
    ], static fn ($part) => $part !== '')));

    return [
        'email' => $email,
        'phone' => trim((string) setting('contact_phone', '')),
        'alt_phone' => trim((string) setting('contact_alt_phone', '')),
        'whatsapp' => preg_replace('/\D+/', '', (string) setting('contact_whatsapp', '')) ?? '',
        'address' => $address,
        'person' => trim((string) setting('contact_person', '')),
    ];
}

function mail_logo_path(): string
{
    $rel = trim((string) setting('company_logo', ''));
    if ($rel === '' || !defined('BASE_PATH')) {
        return '';
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($rel, '/\\'));
    return is_file($full) ? $full : '';
}

/**
 * Inline logo for email clients. WebP is converted to PNG when GD can read it.
 * @return array{cid:string,mime:string,filename:string,data:string}|null
 */
function mail_logo_inline(): ?array
{
    $path = mail_logo_path();
    if ($path === '') {
        return null;
    }

    $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    $data = '';
    $mime = 'image/png';
    $filename = 'logo.png';

    if ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
        $img = @imagecreatefromwebp($path);
        if ($img) {
            imagealphablending($img, false);
            imagesavealpha($img, true);
            ob_start();
            imagepng($img);
            $data = (string) ob_get_clean();
            imagedestroy($img);
        }
    }

    if ($data === '') {
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = $raw;
        $map = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];
        $mime = $map[$ext] ?? 'application/octet-stream';
        $filename = 'logo.' . ($ext !== '' ? $ext : 'png');
    }

    return [
        'cid' => 'company-logo',
        'mime' => $mime,
        'filename' => $filename,
        'data' => $data,
    ];
}

function mail_plain_message(string $name, string $body): string
{
    $name = trim($name) !== '' ? trim($name) : 'Member';
    $company = mail_company_name();
    $contact = mail_contact_details();
    $site = mail_site_url();

    $lines = [
        'Hello ' . $name . ',',
        '',
        trim($body),
        '',
        'Need help?',
    ];
    if ($contact['person'] !== '') {
        $lines[] = $contact['person'];
    }
    if ($contact['email'] !== '') {
        $lines[] = 'Email: ' . $contact['email'];
    }
    if ($contact['phone'] !== '') {
        $lines[] = 'Phone: ' . $contact['phone'];
    }
    if ($contact['alt_phone'] !== '') {
        $lines[] = 'Alternate phone: ' . $contact['alt_phone'];
    }
    if ($contact['whatsapp'] !== '') {
        $lines[] = 'WhatsApp: ' . $contact['whatsapp'];
    }
    if ($contact['address'] !== '') {
        $lines[] = 'Address: ' . $contact['address'];
    }
    if ($site !== '') {
        $lines[] = 'Website: ' . $site;
    }
    $lines[] = '';
    $lines[] = 'This is an automated message from ' . $company . '.';
    $lines[] = '— ' . $company;

    return implode("\n", $lines) . "\n";
}

function mail_linkify(string $escaped): string
{
    return (string) preg_replace_callback(
        '#https?://[^\s<]+#i',
        static function (array $m): string {
            $url = rtrim($m[0], '.,);');
            $trim = substr($m[0], strlen($url));
            return '<a href="' . $url . '" style="color:#6d4aff;text-decoration:underline;">' . $url . '</a>' . $trim;
        },
        $escaped
    );
}

function mail_first_url(string $body): string
{
    if (preg_match('#https?://[^\s]+#i', $body, $m)) {
        return rtrim($m[0], '.,);');
    }
    return '';
}

function mail_body_html(string $body): string
{
    $rows = [];
    $blocks = [];
    $lines = preg_split("/\r\n|\n|\r/", trim($body)) ?: [];

    $flushRows = static function () use (&$rows, &$blocks): void {
        if (!$rows) {
            return;
        }
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;border:1px solid #eceaf6;border-radius:12px;overflow:hidden;">';
        foreach ($rows as $i => $row) {
            $bg = $i % 2 === 0 ? '#f8f7fd' : '#ffffff';
            $html .= '<tr>'
                . '<td style="padding:11px 14px;width:38%;background:' . $bg . ';color:#6b7280;font-size:13px;font-family:Arial,Helvetica,sans-serif;">' . mail_h($row[0]) . '</td>'
                . '<td style="padding:11px 14px;background:' . $bg . ';color:#111827;font-size:14px;font-weight:700;font-family:Arial,Helvetica,sans-serif;">' . mail_linkify(mail_h($row[1])) . '</td>'
                . '</tr>';
        }
        $html .= '</table>';
        $blocks[] = $html;
        $rows = [];
    };

    $count = count($lines);
    for ($i = 0; $i < $count; $i++) {
        $line = trim((string) $lines[$i]);
        if ($line === '') {
            $next = '';
            for ($j = $i + 1; $j < $count; $j++) {
                $next = trim((string) $lines[$j]);
                if ($next !== '') {
                    break;
                }
            }
            $nextIsRow = $next !== '' && preg_match('/^([A-Za-z][A-Za-z0-9 \/]{1,32}):\s+(.+)$/', $next);
            if (!$rows || !$nextIsRow) {
                $flushRows();
            }
            continue;
        }
        if (preg_match('/^([A-Za-z][A-Za-z0-9 \/]{1,32}):\s+(.+)$/', $line, $m) && !preg_match('#^https?://#i', $m[1])) {
            $rows[] = [$m[1], $m[2]];
            continue;
        }
        $flushRows();
        $blocks[] = '<p style="margin:0 0 14px;color:#374151;font-size:15px;line-height:1.65;font-family:Arial,Helvetica,sans-serif;">' . mail_linkify(mail_h($line)) . '</p>';
    }
    $flushRows();

    return implode('', $blocks);
}

function mail_html_message(string $name, string $subject, string $body, bool $logoInline = true): string
{
    $name = trim($name) !== '' ? trim($name) : 'Member';
    $company = mail_company_name();
    $contact = mail_contact_details();
    $site = mail_site_url();
    $title = trim(preg_replace('/^.*?—\s*/u', '', $subject) ?? $subject);
    if ($title === '') {
        $title = $subject;
    }
    $cta = mail_first_url($body);
    $ctaLabel = stripos($body, 'reset') !== false ? 'Reset password' : 'Open member panel';

    if ($logoInline && mail_logo_path() !== '') {
        $logoHtml = '<img src="cid:company-logo" alt="' . mail_h($company) . '" width="168" style="display:block;border:0;max-width:168px;height:auto;">';
    } else {
        $logoHtml = '<div style="color:#ffffff;font-size:22px;font-weight:700;font-family:Arial,Helvetica,sans-serif;">' . mail_h($company) . '</div>';
    }

    $contactRows = '';
    $items = [];
    if ($contact['person'] !== '') {
        $items[] = ['Contact', mail_h($contact['person'])];
    }
    if ($contact['email'] !== '') {
        $items[] = ['Email', '<a href="mailto:' . mail_h($contact['email']) . '" style="color:#14c4d6;text-decoration:none;">' . mail_h($contact['email']) . '</a>'];
    }
    if ($contact['phone'] !== '') {
        $items[] = ['Phone', '<a href="tel:' . mail_h(preg_replace('/\s+/', '', $contact['phone']) ?? $contact['phone']) . '" style="color:#14c4d6;text-decoration:none;">' . mail_h($contact['phone']) . '</a>'];
    }
    if ($contact['alt_phone'] !== '') {
        $items[] = ['Alt. phone', mail_h($contact['alt_phone'])];
    }
    if ($contact['whatsapp'] !== '') {
        $items[] = ['WhatsApp', '<a href="https://wa.me/' . mail_h($contact['whatsapp']) . '" style="color:#14c4d6;text-decoration:none;">' . mail_h($contact['whatsapp']) . '</a>'];
    }
    if ($contact['address'] !== '') {
        $items[] = ['Address', mail_h($contact['address'])];
    }
    if ($site !== '') {
        $items[] = ['Website', '<a href="' . mail_h($site) . '" style="color:#14c4d6;text-decoration:none;">' . mail_h($site) . '</a>'];
    }
    if (!$items) {
        $items[] = ['Support', 'Open Support in the member panel for help.'];
    }
    foreach ($items as $item) {
        $contactRows .= '<tr>'
            . '<td style="padding:4px 0;color:#9ca3af;font-size:12px;width:92px;font-family:Arial,Helvetica,sans-serif;vertical-align:top;">' . $item[0] . '</td>'
            . '<td style="padding:4px 0;color:#e5e7eb;font-size:13px;font-family:Arial,Helvetica,sans-serif;">' . $item[1] . '</td>'
            . '</tr>';
    }

    $button = '';
    if ($cta !== '') {
        $button = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 6px;">'
            . '<tr><td style="background:#6d4aff;border-radius:10px;">'
            . '<a href="' . mail_h($cta) . '" style="display:inline-block;padding:12px 22px;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;font-family:Arial,Helvetica,sans-serif;">' . mail_h($ctaLabel) . '</a>'
            . '</td></tr></table>';
    }

    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . mail_h($subject) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#eef0f7;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef0f7;">'
        . '<tr><td align="center" style="padding:28px 12px;">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden;">'
        . '<tr><td style="background:#090a15;padding:22px 28px;">'
        . $logoHtml
        . '<div style="margin-top:10px;color:#14c4d6;font-size:12px;letter-spacing:.08em;text-transform:uppercase;font-family:Arial,Helvetica,sans-serif;">Member notification</div>'
        . '</td></tr>'
        . '<tr><td style="height:4px;background:#6d4aff;font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;">'
        . '<div style="color:#6d4aff;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;font-family:Arial,Helvetica,sans-serif;">' . mail_h($company) . '</div>'
        . '<h1 style="margin:8px 0 16px;color:#111827;font-size:24px;line-height:1.3;font-family:Arial,Helvetica,sans-serif;">' . mail_h($title) . '</h1>'
        . '<p style="margin:0 0 16px;color:#111827;font-size:15px;font-family:Arial,Helvetica,sans-serif;">Hello ' . mail_h($name) . ',</p>'
        . mail_body_html($body)
        . $button
        . '</td></tr>'
        . '<tr><td style="padding:8px 28px 26px;">'
        . '<p style="margin:0;color:#6b7280;font-size:12px;line-height:1.6;font-family:Arial,Helvetica,sans-serif;">This mailbox is not monitored for replies. Use the contact details below if you need help.</p>'
        . '</td></tr>'
        . '<tr><td style="background:#090a15;padding:22px 28px;">'
        . '<div style="color:#ffffff;font-size:14px;font-weight:700;margin-bottom:10px;font-family:Arial,Helvetica,sans-serif;">Contact ' . mail_h($company) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $contactRows . '</table>'
        . '<div style="margin-top:14px;color:#9ca3af;font-size:12px;line-height:1.5;font-family:Arial,Helvetica,sans-serif;">© ' . date('Y') . ' ' . mail_h($company) . '. All rights reserved.</div>'
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function mail_logo_data_uri(): string
{
    $logo = mail_logo_inline();
    if (!$logo) {
        return '';
    }
    return 'data:' . $logo['mime'] . ';base64,' . base64_encode($logo['data']);
}
