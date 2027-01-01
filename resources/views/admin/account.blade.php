<div>
    <!-- You must be the change you wish to see in the world. - Mahatma Gandhi -->
</div>
@extends('admin.layout')

@section('title', 'Account settings')
@section('breadcrumb', 'Account settings')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">YOUR ACCOUNT</span><h1>Account settings<span>.</span></h1><p>Update your name, login email, or password.</p></div>
    </div>
    @if ($errors->any())
        <div class="admin-alert admin-alert--error" role="alert">Please check the highlighted fields and try again.</div>
    @endif
    <form class="admin-panel admin-edit-form" method="POST" action="{{ route('admin.account.update') }}">
        @csrf
        @method('PUT')
        <div class="admin-form-grid">
            <label class="admin-field">Name <span>*</span><input name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="255" autocomplete="name" required>@error('name')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
            <label class="admin-field">Login email <span>*</span><input name="email" type="email" value="{{ old('email', auth()->user()->email) }}" maxlength="255" autocomplete="username" required>@error('email')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
            <label class="admin-field admin-field--wide">Current password <span>*</span><input name="current_password" type="password" autocomplete="current-password" required><small class="admin-field-hint">Enter your current password to save changes.</small>@error('current_password')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
            <label class="admin-field">New password <input name="password" type="password" autocomplete="new-password" minlength="12"><small class="admin-field-hint">Leave blank to keep your password; otherwise use at least 12 characters.</small>@error('password')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
            <label class="admin-field">Confirm new password <input name="password_confirmation" type="password" autocomplete="new-password"></label>
        </div>
        <div class="admin-form-actions"><button class="admin-button admin-button--dark" type="submit">Save account settings <span>→</span></button></div>
    </form>
@endsection
