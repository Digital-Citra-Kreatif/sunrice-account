{{--
    x-sunrice-mail::layout: the frame of every email. Centred on its own (a 600px column with a fluid fallback;
    Outlook gets a fixed 600px ghost table), a white card with the accent as a thin bar on top, the logo or the
    name, the Markdown slot, then the footer: "© year Name · first line", the other lines, the links, and for
    marketing emails the unsubscribe link. Plain text in the text part (MailPart::isText()).

    Props: frame (MailFrame; default Account::mail()->frame($lang)), lang, preheader (the inbox preview line),
    unsubscribe (URL, marketing emails only), unsubscribeLabel. Slots: subcopy (small print under the content),
    note (a footer line above the unsubscribe link, such as "You get this because…").
--}}
@props(['frame' => null, 'lang' => null, 'preheader' => '', 'unsubscribe' => null, 'unsubscribeLabel' => null])
@php
    $sunriceFrame = $frame instanceof \Sunrice\Account\Mail\MailFrame ? $frame : app(\Sunrice\Account\Mail\MailFrames::class)->frame($lang);
    $sunriceLang = is_string($lang) && $lang !== '' ? $lang : app()->getLocale();
    $sunriceLines = $sunriceFrame->lines;
    $sunriceFirst = array_shift($sunriceLines);
    $sunriceCopyright = '© '.date('Y').' '.$sunriceFrame->name.($sunriceFirst !== null ? ' · '.$sunriceFirst : '');
    $sunriceUnsubscribeLabel = is_string($unsubscribeLabel) && $unsubscribeLabel !== '' ? $unsubscribeLabel : __('account::emails.frame.unsubscribe', [], $sunriceLang);
    $sunriceFont = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
@endphp
@if (\Sunrice\Account\Mail\MailPart::isText())
{{ $sunriceFrame->name }}

{!! preg_replace('/^#{1,6}\s+/m', '', trim(strip_tags((string) $slot))) !!}
@isset($subcopy)

{!! \Sunrice\Account\Mail\MailPart::plain((string) $subcopy) !!}
@endisset

--
{{ $sunriceCopyright }}
@foreach ($sunriceLines as $sunriceLine)
{{ $sunriceLine }}
@endforeach
@foreach ($sunriceFrame->links as $sunriceLink)
{{ $sunriceLink['label'] }}: {{ $sunriceLink['url'] }}
@endforeach
@isset($note)
{!! trim(strip_tags((string) $note)) !!}
@endisset
@if (is_string($unsubscribe) && $unsubscribe !== '')
{{ $sunriceUnsubscribeLabel }}: {{ $unsubscribe }}
@endif
@else
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $sunriceLang) }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $sunriceFrame->name }}</title>
<style>
:root { color-scheme: light dark; supported-color-schemes: light dark; }
body { margin: 0; padding: 0; }
@media only screen and (max-width: 620px) {
.sm-outer { padding: 12px 8px 24px !important; }
.sm-pad { padding-left: 20px !important; padding-right: 20px !important; }
.sm-button, .sm-button table, .sm-button td, .sm-button a { width: 100% !important; box-sizing: border-box; }
.sm-code { font-size: 28px !important; letter-spacing: 6px !important; }
.sm-details-label { width: 96px !important; }
}
@media (prefers-color-scheme: dark) {
.sm-bg { background-color: #121212 !important; }
.sm-card { background-color: #1e1e1e !important; border-left-color: #333333 !important; border-right-color: #333333 !important; border-bottom-color: #333333 !important; }
.sm-name, .sm-content h1, .sm-content h2, .sm-content h3, .sm-content strong, .sm-strong { color: #f2f2f2 !important; }
.sm-content, .sm-content p, .sm-content li, .sm-content td, .sm-text { color: #dcdcdc !important; }
.sm-muted, .sm-footer, .sm-footer a, .sm-content th { color: #a3a3a3 !important; }
.sm-panel { background-color: #2a2a2a !important; border-color: #3a3a3a !important; }
.sm-rule, .sm-details td { border-color: #333333 !important; }
.sm-logo { background-color: #ffffff !important; padding: 6px 8px !important; border-radius: 6px !important; }
.sm-button-ink td { background-color: #f2f2f2 !important; }
.sm-button-ink a { color: #121212 !important; }
.sm-content a:not(.sm-btn), .sm-muted a { color: #f2f2f2 !important; }
}
</style>
<!--[if mso]><style>body, table, td, a, p, h1, h2, h3, li, div { font-family: Arial, sans-serif !important; }</style><![endif]-->
{!! $head ?? '' !!}
</head>
<body class="sm-bg" style="margin:0;padding:0;width:100%;background-color:#f4f3f0;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
@if ((string) $preheader !== '')
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:transparent;">{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $preheader))), 140) }}&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;</div>
@endif
<table class="sm-bg" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f3f0" style="width:100%;background-color:#f4f3f0;border-collapse:collapse;">
<tr>
<td class="sm-outer" align="center" style="padding:32px 16px 40px;">
<!--[if mso]><table role="presentation" align="center" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" align="center" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;margin:0 auto;border-collapse:collapse;">
<tr>
<td>
<table class="sm-card" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;background-color:#ffffff;border:1px solid #e7e5e0;border-top:4px solid {{ $sunriceFrame->color }};border-radius:8px;border-collapse:separate;">
<tr>
<td class="sm-pad" align="left" style="padding:28px 32px 0;text-align:left;">
<a href="{{ $sunriceFrame->url }}" style="text-decoration:none;display:inline-block;">
@if ($sunriceFrame->logo !== null)
<img class="sm-logo" src="{{ $sunriceFrame->logo }}" alt="{{ $sunriceFrame->name }}" @if ($sunriceFrame->logoWidth) width="{{ $sunriceFrame->logoWidth }}" @endif @if ($sunriceFrame->logoHeight) height="{{ $sunriceFrame->logoHeight }}" @endif style="display:block;border:0;outline:none;text-decoration:none;font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:18px;line-height:24px;font-weight:700;color:#1b1b1b;@if ($sunriceFrame->logoWidth)width:{{ $sunriceFrame->logoWidth }}px;@endif @if ($sunriceFrame->logoHeight)height:{{ $sunriceFrame->logoHeight }}px;@endif max-width:240px;max-height:48px;">
@else
<span class="sm-name" style="font-family:{{ $sunriceFont }};font-size:20px;line-height:28px;font-weight:700;letter-spacing:0.3px;color:#1b1b1b;">{{ $sunriceFrame->name }}</span>
@endif
</a>
</td>
</tr>
<tr>
<td class="sm-pad sm-content" align="left" style="padding:24px 32px 32px;text-align:left;font-family:{{ $sunriceFont }};font-size:16px;line-height:24px;color:#2b2b2b;">
{!! \Illuminate\Mail\Markdown::parse((string) $slot) !!}
@isset($subcopy)
<div class="sm-rule" style="border-top:1px solid #ebe9e4;margin:24px 0 0;padding:16px 0 0;"><div class="sm-muted" style="font-family:{{ $sunriceFont }};font-size:13px;line-height:20px;color:#6b6b6b;word-break:break-word;">{!! str_replace(['<p>', '</p>'], ['<div style="margin:0;">', '</div>'], (string) \Illuminate\Mail\Markdown::parse((string) $subcopy)) !!}</div></div>
@endisset
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td class="sm-pad sm-footer" align="left" style="padding:20px 32px 0;text-align:left;font-family:{{ $sunriceFont }};font-size:13px;line-height:20px;color:#6b6b6b;">
<div style="margin:0 0 4px;">{{ $sunriceCopyright }}</div>
@foreach ($sunriceLines as $sunriceLine)
<div style="margin:0 0 4px;">{{ $sunriceLine }}</div>
@endforeach
@if ($sunriceFrame->links !== [])
<div style="margin:8px 0 0;">@foreach ($sunriceFrame->links as $sunriceLink)@if (! $loop->first)<span style="color:#b5b2ab;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endif<a href="{{ $sunriceLink['url'] }}" style="color:#6b6b6b;text-decoration:underline;">{{ $sunriceLink['label'] }}</a>@endforeach</div>
@endif
@isset($note)
<div style="margin:12px 0 0;">{{ $note }}</div>
@endisset
@if (is_string($unsubscribe) && $unsubscribe !== '')
<div style="margin:8px 0 0;"><a href="{{ $unsubscribe }}" style="color:#6b6b6b;text-decoration:underline;">{{ $sunriceUnsubscribeLabel }}</a></div>
@endif
</td>
</tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td>
</tr>
</table>
</body>
</html>
@endif
