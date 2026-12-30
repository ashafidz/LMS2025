{{-- Gaya dan JS pratinjau (Run 9b). Dipush oleh halaman yang memuat panel pratinjau. --}}
@push('styles')
    @include('student.assessments.partials._styles')
    <style>
        .rs-pv__toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 8px; }
        .rs-pv__toolbar [aria-pressed="true"] { background: #6c757d; color: #fff; }
        .rs-pv__score { font-weight: 600; }
        .rs-pv__result.is-correct { color: #2e7d32; }
        .rs-pv__result.is-partial { color: #b9770e; }
        .rs-pv__result.is-wrong { color: #c0392b; }
        .rs-pv__key { background: #f4f6f8; border-radius: 4px; padding: 6px 8px; }
        .rs-pv-dialog { width: min(1100px, 96vw); max-height: 92vh; border: 0; border-radius: 8px; padding: 0; margin: auto; }
        .rs-pv-dialog:not([open]) { display: none; }
        .rs-pv-dialog::backdrop { background: rgba(0, 0, 0, .45); }
        .rs-pv-dialog__head { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 12px 16px; border-bottom: 1px solid #eceef1; position: sticky; top: 0; background: #fff; z-index: 2; }
        .rs-pv-dialog__body { padding: 16px; }
    </style>
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" integrity="sha384-eeLEhtwdMwD3X9y+8P3Cn7Idl/M+w8H4uZqkgD/2eJVkWIN1yKzEj6XegJ9dL3q0" crossorigin="anonymous"></script>
    <script src="{{ asset('js/assessment-mechanisms.js') }}"></script>
    <script src="{{ asset('js/assessment-preview.js') }}"></script>
@endpush
