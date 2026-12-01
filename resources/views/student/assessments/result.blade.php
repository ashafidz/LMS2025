@extends('layouts.app-layout')

@section('title', $assessment->title)

@section('content')
    {{-- Placeholder Run 8a: tampilan hasil dibuat di Run 8b. Kunci hanya ada di data bila reveal_answers. --}}
    <div class="container py-4" id="assessment-result">
        <h1 class="h4">{{ $assessment->title }}</h1>
        <p>Skor: {{ $result['total_points'] === null ? 'belum ada data' : $result['total_points'].' / '.$result['max_points'] }}</p>
        <script type="application/json" id="assessment-result-data">@json($result)</script>
    </div>
@endsection
