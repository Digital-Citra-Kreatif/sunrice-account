{{-- The HTML of x-sunrice-mail::button (printed on one line). $url, $label, $frame (MailFrame), $align. No align="left" on the table: it would float it, and the text under it would ride up. --}}
<div class="sm-button{{ $frame->isDark() ? ' sm-button-ink' : '' }}" style="margin:8px 0 24px;text-align:{{ $align }};">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" @if ($align === 'center') align="center" @endif style="border-collapse:separate;{{ $align === 'center' ? 'margin:0 auto;' : '' }}">
<tr>
<td align="center" bgcolor="{{ $frame->color }}" style="border-radius:6px;background-color:{{ $frame->color }};mso-padding-alt:13px 28px;">
<a class="sm-btn" href="{{ $url }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 28px;min-width:120px;font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:16px;line-height:18px;font-weight:600;color:{{ $frame->onColor() }};text-decoration:none;text-align:center;border-radius:6px;mso-line-height-rule:exactly;">{{ $label }}</a>
</td>
</tr>
</table>
</div>
