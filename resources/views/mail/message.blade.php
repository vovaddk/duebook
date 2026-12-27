<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="margin:0;padding:32px 16px;background:#eef5f0;font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#14251c">
    <div style="max-width:560px;margin:0 auto;background:#fff;padding:32px">
        <p style="margin-top:0">{{ __('mail.greeting') }}</p>
        @foreach ($paragraphs as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
        <p><a href="{{ $url }}" style="display:inline-block;padding:12px 20px;background:#0f5132;color:#fff;text-decoration:none">{{ $action }}</a></p>
        <p style="color:#55655c;font-size:14px">{{ $note }}</p>
        <p style="margin-bottom:0">{{ $from }}</p>
    </div>
</body>
</html>
