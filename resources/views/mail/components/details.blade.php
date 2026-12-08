{{--
    x-sunrice-mail::details: label / value rows (a new account's name, email, date; an order's number,
    customer, total). Props: rows (array label => value, or list of [label, value]; values are text,
    an HtmlString is printed as is). Text part: "Label: value" lines.
--}}
@props(['rows' => []])
@php
    $smRows = [];
    foreach ($rows as $smKey => $smValue) {
        if (is_array($smValue) && array_is_list($smValue) && count($smValue) === 2) {
            [$smKey, $smValue] = $smValue;
        }
        if ($smValue === null || (is_string($smValue) && trim($smValue) === '')) {
            continue;
        }
        $smRows[] = [(string) $smKey, $smValue];
    }
@endphp
@if ($smRows !== [])
@if (\Sunrice\Account\Mail\MailPart::isText())
@foreach ($smRows as [$smLabel, $smValue])
{{ $smLabel }}: {{ trim(strip_tags((string) $smValue)) }}
@endforeach
@else
{!! \Sunrice\Account\Mail\MailPart::oneLine(view('account::mail.html.details', ['rows' => $smRows])->render()) !!}
@endif
@endif
