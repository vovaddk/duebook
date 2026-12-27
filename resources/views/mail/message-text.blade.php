{{ __('mail.greeting') }}

@foreach ($paragraphs as $paragraph)
{!! $paragraph !!}

@endforeach
{!! $action !!}: {!! $url !!}

{!! $note !!}

{!! $from !!}
