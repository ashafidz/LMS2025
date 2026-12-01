@extends('layouts.app-layout')

@section('title', $assessment->title)

@section('content')
    {{-- Placeholder Run 8a: tampilan pengerjaan dan JS dibuat di Run 8b. Data tanpa kunci jawaban. --}}
    <div class="container py-4" id="assessment-take">
        <h1 class="h4">{{ $assessment->title }}</h1>
        <script type="application/json" id="assessment-data">@json($payload)</script>
    </div>
@endsection
