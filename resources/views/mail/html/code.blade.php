{{-- The HTML of x-sunrice-mail::code. $code, $label, $note. --}}
<div class="sm-panel" style="margin:4px 0 20px;padding:20px 16px;background-color:#f6f5f2;border:1px solid #ebe9e4;border-radius:8px;text-align:center;">
@if (filled($label))
<div class="sm-muted" style="margin:0 0 6px;font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:13px;line-height:18px;color:#6b6b6b;">{{ $label }}</div>
@endif
<div class="sm-code sm-strong" style="font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', 'Courier New', monospace;font-size:32px;line-height:40px;font-weight:700;letter-spacing:8px;color:#1b1b1b;-webkit-user-select:all;user-select:all;">{{ $code }}</div>
@if (filled($note))
<div class="sm-muted" style="margin:6px 0 0;font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;font-size:13px;line-height:18px;color:#6b6b6b;">{{ $note }}</div>
@endif
</div>
