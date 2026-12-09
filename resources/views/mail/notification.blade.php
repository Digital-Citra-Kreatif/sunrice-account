{{--
    The account emails' markdown template, in the shared frame (x-sunrice-mail::layout: Account::mail()->frame()):
    the heading, the first line, then a sign-in code in a panel ($code) or label / value rows ($details), the
    other lines, the button, and the lines after it in small grey text. No signature: the frame shows the site.
    An app replaces one email's body with resources/views/vendor/account/emails/{key}.blade.php.
    $mailFrame, $lang, $heading (else the greeting), $hello ("Hi Budi," above the first line), $preheader, $code, $codeLabel, $codeNote, $details (label => value),
    $notes (small grey lines at the end).
--}}
@php
    $smIntro = $introLines;
    $smFirst = array_shift($smIntro);
    $smHeading = ($heading ?? '') !== '' ? $heading : ($greeting ?? '');
@endphp
<x-sunrice-mail::layout :frame="$mailFrame ?? null" :lang="$lang ?? null" :preheader="($preheader ?? '') !== '' ? $preheader : (string) $smFirst">
@if ($smHeading !== '')
# {{ $smHeading }}
@endif

@if (($hello ?? '') !== '')
{{ $hello }}

@endif
@if ($smFirst !== null)
{{ $smFirst }}
@endif

@if (($code ?? '') !== '')
<x-sunrice-mail::code :label="$codeLabel ?? null" :note="$codeNote ?? null">{{ $code }}</x-sunrice-mail::code>

@endif
@if (! empty($details))
<x-sunrice-mail::details :rows="$details" />

@endif
@foreach ($smIntro as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-sunrice-mail::button :url="$actionUrl" :frame="$mailFrame ?? null">{{ $actionText }}</x-sunrice-mail::button>

@endisset
@foreach ($outroLines as $line)
<x-sunrice-mail::muted>{{ $line }}</x-sunrice-mail::muted>

@endforeach
@foreach ($notes ?? [] as $line)
<x-sunrice-mail::muted>{{ $line }}</x-sunrice-mail::muted>

@endforeach
@if (! empty($salutation))
{{ $salutation }}
@endif
@isset($actionText)
<x-slot:subcopy>
{{ __('account::emails.trouble', ['action' => $actionText], $lang ?? null) }} <span style="word-break:break-all;">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-sunrice-mail::layout>
