{{--
    x-sunrice-mail::panel: a callout (payment instructions, a gift message, a balance) on a tinted
    background. Its slot is Markdown. Text part: the slot as text.
--}}
@if (\Sunrice\Account\Mail\MailPart::isText())
{!! \Sunrice\Account\Mail\MailPart::plain((string) $slot) !!}
@else
{!! \Sunrice\Account\Mail\MailPart::oneLine(view('account::mail.html.panel', ['html' => \Illuminate\Mail\Markdown::parse(trim((string) $slot))])->render()) !!}
@endif
