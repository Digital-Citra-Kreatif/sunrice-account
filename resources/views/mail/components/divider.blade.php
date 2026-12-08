{{-- x-sunrice-mail::divider: a thin line between sections. Text part: a blank line. --}}
@if (! \Sunrice\Account\Mail\MailPart::isText())
<div class="sm-rule" style="border-top:1px solid #ebe9e4;height:0;line-height:0;font-size:0;margin:24px 0;">&nbsp;</div>
@endif
