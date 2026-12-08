{{-- x-sunrice-mail::muted: small grey text (how long a code works, "if this wasn't you…"). Text part: the text. --}}
@if (\Sunrice\Account\Mail\MailPart::isText())
{!! \Sunrice\Account\Mail\MailPart::plain((string) $slot) !!}
@else
<div class="sm-muted" style="margin:0 0 16px;font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:14px;line-height:21px;color:#6b6b6b;">{!! \Sunrice\Account\Mail\MailPart::oneLine(str_replace(['<p>', '</p>'], ['<div style="margin:0;">', '</div>'], (string) \Illuminate\Mail\Markdown::parse(trim((string) $slot)))) !!}</div>
@endif
