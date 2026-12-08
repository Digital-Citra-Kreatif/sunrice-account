{{--
    x-sunrice-mail::button: the main action, a bulletproof button (a table cell in the accent with a padded
    link, 44px tall; full width on phones). Text part: "Label: url". Props: url, frame (default the app's),
    align (left|center). Put it on a line of its own with blank lines around it.
--}}
@props(['url', 'frame' => null, 'align' => 'left'])
@php($smFrame = $frame instanceof \Sunrice\Account\Mail\MailFrame ? $frame : app(\Sunrice\Account\Mail\MailFrames::class)->frame())
@if (\Sunrice\Account\Mail\MailPart::isText())
{{ trim((string) $slot) }}: {{ $url }}
@else
{!! \Sunrice\Account\Mail\MailPart::oneLine(view('account::mail.html.button', ['url' => $url, 'label' => trim((string) $slot), 'frame' => $smFrame, 'align' => $align === 'center' ? 'center' : 'left'])->render()) !!}
@endif
