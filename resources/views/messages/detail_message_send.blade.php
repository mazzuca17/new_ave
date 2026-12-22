@extends('layouts.app_system')

@section('content')
    @include('messages.detalle', ['mensaje' => $data_message, 'recibido' => false])
@endsection
