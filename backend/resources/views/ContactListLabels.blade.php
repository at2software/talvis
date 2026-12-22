<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { size: 210mm 297mm; margin: 0; }
    html, body { margin: 0; padding: 0; font-family: Helvetica, Arial, sans-serif; color: #000; }
    .page { position: relative; width: 210mm; height: 296mm; overflow: hidden; page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    .label { position: absolute; overflow: hidden; box-sizing: border-box; }
    .label.outline { border: 0.2mm dashed #999; }
    .label .text { position: absolute; left: {{ $padding }}mm; right: {{ $padding }}mm; line-height: 1.2; white-space: nowrap; overflow: hidden; }
</style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page">
        @foreach ($page as $slot)
            <div class="label{{ $outline ? ' outline' : '' }}" style="left: {{ $slot['left'] }}mm; top: {{ $slot['top'] }}mm; width: {{ $sheet['width'] }}mm; height: {{ $sheet['height'] }}mm;">
                @if ($slot['lines'])
                    <div class="text" style="top: {{ $slot['text_top'] }}mm; font-size: {{ $slot['font_size'] }}pt;">
                        @foreach ($slot['lines'] as $line)
                            <div>{{ $line }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
</body>
</html>
