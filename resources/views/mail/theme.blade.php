{{--
    The CSS the emails of x-sunrice-mail::layout are inlined with (Laravel's CssToInlineStyles): only what
    Markdown writes inside the card (headings, paragraphs, lists, links, tables, quotes); components wrap their HTML in a div, so the table rules skip them. The layout and the
    components carry their own inline styles; dark mode is in the layout's <style>. $mailFrame (MailFrame) or the app's.
--}}
@php($sunriceFrame = ($mailFrame ?? null) instanceof \Sunrice\Account\Mail\MailFrame ? $mailFrame : app(\Sunrice\Account\Mail\MailFrames::class)->frame($lang ?? null))
.sm-content h1, .sm-content h2, .sm-content h3, .sm-content p, .sm-content ul, .sm-content ol, .sm-content blockquote, .sm-content > table th, .sm-content > table td { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; }
.sm-content h1 { margin: 0 0 12px; color: #1b1b1b; font-size: 22px; line-height: 30px; font-weight: 700; letter-spacing: -0.2px; }
.sm-content h2 { margin: 24px 0 8px; color: #1b1b1b; font-size: 17px; line-height: 24px; font-weight: 700; }
.sm-content h3 { margin: 20px 0 6px; color: #1b1b1b; font-size: 15px; line-height: 22px; font-weight: 700; }
.sm-content p { margin: 0 0 16px; color: #2b2b2b; font-size: 16px; line-height: 24px; }
.sm-content ul, .sm-content ol { margin: 0 0 16px; padding: 0 0 0 22px; color: #2b2b2b; font-size: 16px; line-height: 24px; }
.sm-content li { margin: 0 0 4px; }
.sm-content a { color: {{ $sunriceFrame->linkColor() }}; text-decoration: underline; }
.sm-content strong { font-weight: 700; color: #1b1b1b; }
.sm-content blockquote { margin: 0 0 16px; padding: 12px 16px; border-left: 3px solid {{ $sunriceFrame->color }}; background-color: #f6f5f2; color: #2b2b2b; }
.sm-content blockquote p { margin: 0; }
.sm-content hr { border: 0; border-top: 1px solid #ebe9e4; margin: 24px 0; }
.sm-content code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; background-color: #f6f5f2; padding: 1px 4px; border-radius: 4px; }
.sm-content > table { width: 100%; border-collapse: collapse; margin: 0 0 16px; }
.sm-content > table th { padding: 0 0 8px; border-bottom: 1px solid #ebe9e4; color: #6b6b6b; font-size: 12px; line-height: 16px; font-weight: 600; text-align: left; }
.sm-content > table td { padding: 10px 0; border-bottom: 1px solid #ebe9e4; color: #2b2b2b; font-size: 15px; line-height: 22px; vertical-align: top; }
.sm-content img { border: 0; max-width: 100%; height: auto; }
