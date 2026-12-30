<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5d800">
    <title>Admin sign in · Agilixbiz</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="admin-login-page">
    <main class="admin-login">
        <a class="admin-brand admin-brand--login" href="{{ route('home') }}"><span class="admin-brand__mark">a</span><span>agilix<span>biz</span><small>STORE ADMIN</small></span></a>
        <section class="admin-login__card">
            <span class="admin-eyebrow">YOUR STORE, YOUR WAY</span>
            <h1>Welcome back.</h1>
            <p>Sign in to manage your products and categories.</p>
            @if ($errors->any())
                <div class="admin-alert admin-alert--error" role="alert">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('admin.login.store') }}" class="admin-form">
                @csrf
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                @error('email')<span class="admin-field-error">{{ $message }}</span>@enderror
                <label for="password">Password</label>
                <div class="admin-password">
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    <button class="admin-password__toggle" type="button" aria-label="Show password" aria-controls="password" aria-pressed="false" data-password-toggle hidden>
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                            <path d="M4 4 20 20" data-password-slash hidden></path>
                        </svg>
                    </button>
                </div>
                @error('password')<span class="admin-field-error">{{ $message }}</span>@enderror
                <label class="admin-check"><input name="remember" type="checkbox" value="1"><span>Keep me signed in</span></label>
                <button class="admin-button admin-button--dark admin-button--full" type="submit">Sign in <span>→</span></button>
            </form>
        </section>
        <a class="admin-login__back" href="{{ route('home') }}">← Back to the storefront</a>
    </main>
</body>
</html>
