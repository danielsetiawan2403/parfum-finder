<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verifikasi Alamat Email</title>
</head>
<body style="margin:0; padding:24px 12px; background:#f3f4f6; font-family:Arial, Helvetica, sans-serif; color:#1f2937; line-height:1.55;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                       style="max-width:520px; background:#ffffff; border-radius:12px; overflow:hidden;">
                    <tr>
                        <td style="background:#dc3545; color:#ffffff; padding:18px 24px; font-size:18px; font-weight:bold;">
                            Parfum Finder
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px; font-size:15px;">
                            <h1 style="margin:0 0 14px; font-size:20px; color:#111827;">Verifikasi Email Kamu</h1>
                            <p style="margin:0 0 12px;">Halo {{ $recipientName }},</p>
                            <p style="margin:0 0 14px;">
                                Terima kasih telah mendaftar di Parfum Finder. Masukkan kode verifikasi 6 digit berikut pada halaman verifikasi di aplikasi:
                            </p>
                            <div style="margin:18px 0; padding:16px; background:#fff3f3; border:1px dashed #dc3545; border-radius:8px; text-align:center;">
                                <div style="font-size:12px; color:#6b7280; margin-bottom:4px;">KODE VERIFIKASI</div>
                                <div style="font-size:32px; font-weight:bold; letter-spacing:8px; color:#dc3545; font-family:Consolas, monospace;">
                                    {{ $verificationCode }}
                                </div>
                            </div>
                            <p style="margin:0 0 14px; font-size:14px; color:#374151; text-align:center;">
                                Atau klik tombol di bawah ini untuk verifikasi langsung:
                            </p>
                            <p style="margin:16px 0; text-align:center;">
                                <a href="{{ $verificationUrl }}"
                                   style="display:inline-block; background:#dc3545; color:#ffffff; text-decoration:none; font-weight:bold; padding:12px 24px; border-radius:999px;">
                                    Verifikasi Email Sekarang
                                </a>
                            </p>
                            <p style="margin:0 0 12px; font-size:13px; color:#6b7280;">
                                Kode dan tautan ini berlaku selama {{ $expiresMinutes }} menit. Setelah verifikasi berhasil, kamu akan diarahkan ke halaman login.
                            </p>
                            <p style="margin:24px 0 0;">Salam,<br>Tim Parfum Finder</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:14px 24px; background:#f9fafb; font-size:12px; color:#6b7280;">
                            Jika kamu tidak merasa mendaftar di Parfum Finder, abaikan email ini.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
