@extends('layouts.app-layout')

@section('title', $assessment->title)

@section('content')
    {{-- Placeholder Run 8a: stage persiapan dan tes suara dibuat di Run 8b. --}}
    <div class="container py-4">
        <h1 class="h4">{{ $assessment->title }}</h1>
        <p class="text-muted">{{ $profile['label'] ?? $assessment->profile_key }}</p>

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <ul>
            @foreach ($assessment->parts as $part)
                <li>{{ $part->title }} ({{ $part->time_limit_minutes ? $part->time_limit_minutes.' menit' : 'Tanpa batas' }})</li>
            @endforeach
        </ul>

        @if ($attemptsLeft !== null)
            <p>Sisa kesempatan: {{ $attemptsLeft }}</p>
        @endif

        @if ($ongoing)
            <a href="{{ route('student.assessment.take', $ongoing) }}" class="btn btn-primary">Lanjutkan</a>
        @else
            <form method="POST" action="{{ route('student.assessment.begin', $assessment) }}">
                @csrf
                <button type="submit" class="btn btn-primary">Mulai</button>
            </form>
        @endif
    </div>
@endsection
