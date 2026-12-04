{{ $title }}

@if ($code)
{{ $code }}

@endif
@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($action)
{{ $action['label'] }}: {{ $action['url'] }}
@endif
