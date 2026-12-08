{{--
    x-sunrice-mail::code: a code to type or copy (a sign-in code, a gift card code) in a panel, large and
    spaced, in a monospace font, selectable in one go. Props: label (small line above it, optional),
    note (small line under it, optional). Text part: "Label: CODE".
--}}
@props(['label' => null, 'note' => null])
@if (\Sunrice\Account\Mail\MailPart::isText())
{{ filled($label) ? $label.': ' : '' }}{{ trim((string) $slot) }}@if (filled($note))

{{ $note }}@endif
@else
{!! \Sunrice\Account\Mail\MailPart::oneLine(view('account::mail.html.code', ['code' => trim((string) $slot), 'label' => $label, 'note' => $note])->render()) !!}
@endif
