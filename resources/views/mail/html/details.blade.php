{{-- The HTML of x-sunrice-mail::details. $rows: list of [label, value]. --}}
<div class="sm-details" style="margin:4px 0 24px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
@foreach ($rows as [$label, $value])
<tr>
<td class="sm-muted sm-details-label" valign="top" width="128" style="width:128px;padding:10px 12px 10px 0;border-top:1px solid #ebe9e4;{{ $loop->last ? 'border-bottom:1px solid #ebe9e4;' : '' }}font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:14px;line-height:21px;color:#6b6b6b;vertical-align:top;">{{ $label }}</td>
<td class="sm-text" valign="top" style="padding:10px 0;border-top:1px solid #ebe9e4;{{ $loop->last ? 'border-bottom:1px solid #ebe9e4;' : '' }}font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:15px;line-height:21px;color:#1b1b1b;vertical-align:top;word-break:break-word;">{{ $value }}</td>
</tr>
@endforeach
</table>
</div>
