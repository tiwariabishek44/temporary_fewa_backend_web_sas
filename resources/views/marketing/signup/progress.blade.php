@extends('marketing.layout', ['title' => __('marketing.signup.progress.title', ['name' => $signupRequest->organization_name])])

@section('content')
    <section style="padding:6rem 0;">
        <div class="container" style="max-width:540px;text-align:center;">
            <div id="spinner" style="width:64px;height:64px;border:4px solid #334155;border-top-color:#6366f1;border-radius:50%;margin:0 auto 1.5rem;animation:spin 1s linear infinite;"></div>
            <h1 id="progress-title" style="font-size:2rem;color:#f8fafc;margin-bottom:.75rem;">{{ __('marketing.signup.progress.title', ['name' => $signupRequest->organization_name]) }}</h1>
            <p id="progress-body" style="color:#94a3b8;margin-bottom:1.5rem;">
                {{ __('marketing.signup.progress.body') }}
            </p>
            <a id="login-link" href="#" class="btn btn-primary btn-lg" style="display:none;">{{ __('marketing.signup.progress.open_workspace') }}</a>
            <p id="failed-cta" style="display:none;color:#fca5a5;">
                {{ __('marketing.signup.progress.failed_body') }} <a href="{{ route('marketing.contact.show') }}" style="color:#a5b4fc;">{{ __('marketing.signup.progress.contact') }}</a>.
            </p>
        </div>
    </section>

    @push('head')
    <style>@keyframes spin{to{transform:rotate(360deg)}}</style>
    @endpush

    @push('scripts')
    <script>
        (function () {
            const statusUrl = @json(route('marketing.signup.status', ['signupRequest' => $signupRequest->id]));
            const READY_TITLE = @json(__('marketing.signup.progress.ready_title'));
            const READY_BODY = @json(__('marketing.signup.progress.ready_body'));
            const FAILED_TITLE = @json(__('marketing.signup.progress.failed_title'));
            const spinner = document.getElementById('spinner');
            const title = document.getElementById('progress-title');
            const body = document.getElementById('progress-body');
            const link = document.getElementById('login-link');
            const failed = document.getElementById('failed-cta');

            const poll = async () => {
                try {
                    const res = await fetch(statusUrl, {headers: {'Accept': 'application/json'}});
                    if (!res.ok) throw new Error('status check failed');
                    const data = await res.json();

                    if (data.state === 'ready' && data.login_url) {
                        spinner.style.display = 'none';
                        title.textContent = READY_TITLE;
                        body.textContent = READY_BODY;
                        link.href = data.login_url;
                        link.style.display = 'inline-block';
                        setTimeout(() => { window.location.href = data.login_url; }, 800);
                        return;
                    }

                    if (data.state === 'failed') {
                        spinner.style.display = 'none';
                        title.textContent = FAILED_TITLE;
                        body.style.display = 'none';
                        failed.style.display = 'block';
                        return;
                    }

                    setTimeout(poll, 2000);
                } catch (e) {
                    setTimeout(poll, 4000);
                }
            };
            setTimeout(poll, 1500);
        })();
    </script>
    @endpush
@endsection
