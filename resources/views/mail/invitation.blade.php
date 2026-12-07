<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $challenge ? 'A GUIT4R battle challenge' : 'You’re invited to GUIT4R' }}</title>
</head>
<body style="margin:0; padding:0; background-color:#111116; color:#f5f4fa; font-family:Arial, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#111116">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#1b1b23"
                    style="max-width:560px; border:1px solid #353540; border-radius:16px; text-align:left;">
                    <tr>
                        <td style="padding:24px 24px 18px; border-bottom:1px solid #353540;">
                            <span style="font-size:26px; font-weight:900; letter-spacing:-1px; color:#f5f4fa;">GUIT<span style="color:#d3f879;">4</span>R<span style="color:#d3f879;">.</span></span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <h1 style="margin:0 0 14px; font-size:28px; line-height:1.15; color:#f5f4fa;">
                                {{ $challenge ? 'You’ve been challenged' : 'You’re invited' }}
                            </h1>
                            <p style="margin:0 0 10px; font-size:16px; line-height:1.5; color:#f5f4fa;">
                                <strong style="color:#d2c4ff;">{{ '@'.$sender }}</strong>
                                {{ $challenge ? 'challenged you to a guitar battle on GUIT4R.' : 'invited you to join GUIT4R.' }}
                            </p>
                            <p style="margin:0 0 22px; font-size:16px; line-height:1.5; color:#b6b5c3;">
                                {{ $challenge ? 'Create your account with this email address to view the challenge and decide whether to accept it.' : 'Use this email address when you create your account.' }}
                            </p>
                            <table role="presentation" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td bgcolor="#d3f879" style="border-radius:9px; mso-padding-alt:13px 20px;">
                                        <a href="{{ $link }}" style="display:inline-block; padding:13px 20px; color:#182108; font-size:16px; line-height:20px; font-weight:bold; text-decoration:none;">Open invitation</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
