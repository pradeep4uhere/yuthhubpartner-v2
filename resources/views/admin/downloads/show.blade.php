
@extends('layouts.app')

@section('content')

<main class="admin-export-details-page">



    <section class="aed-content">

        <div
            data-react-app="admin-export-details"
            data-export-status-url="{{ route('admin.downloads.status', $export) }}"
            data-export-index-url="{{ route('admin.downloads.index') }}"
        >
            <div>Loading export monitoring...</div>
        </div>

    </section>

</main>

@endsection
