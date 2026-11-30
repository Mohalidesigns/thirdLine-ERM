@extends('reports.pdf.layout')

{{--
    The board pack body. Sections come from BoardPackAssembler in the order the
    organization configured; each renders its own partial. Sections follow on
    from one another: half of them are a tile row and a sentence, and a page
    each left a pack that was mostly white space.
--}}

@section('body')
    @foreach ($sections as $index => $section)
        <div class="section-block @if ($index > 0) section-flow @endif">
            <a name="{{ $section['anchor'] }}"></a>
            <h1 class="section">{{ $index + 1 }}. {{ $section['title'] }}</h1>

            @includeIf('reports.pdf.sections.'.$section['key'], ['data' => $section['data']])
        </div>
    @endforeach
@endsection
