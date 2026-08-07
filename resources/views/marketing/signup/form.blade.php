@extends('marketing.layout', ['title' => __('marketing.signup.title')])

@section('content')
    <section style="padding:4rem 0 3rem;">
        <div class="container" style="max-width:640px;">
            <div style="text-align:center;margin-bottom:2rem;">
                <h1 style="font-size:2rem;color:#f8fafc;margin-bottom:.5rem;">{{ __('marketing.signup.title') }}</h1>
                <p style="color:#94a3b8;">{{ __('marketing.signup.subtitle') }}</p>
            </div>

            @if($plan)
                <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:1.25rem;margin-bottom:1.5rem;display:flex;justify-content:space-between;align-items:center;">
                    <div>
                        <div style="font-size:.75rem;color:#64748b;text-transform:uppercase;letter-spacing:.05em;">{{ __('marketing.signup.selected_plan') }}</div>
                        <div style="color:#f8fafc;font-weight:600;font-size:1.05rem;">{{ $plan->name }}</div>
                    </div>
                    <div style="color:#cbd5e1;font-size:.95rem;">NPR {{ number_format((float) $plan->price_monthly) }}{{ __('marketing.pricing.per_month') }}</div>
                </div>
            @endif

            @if($errors->any())
                <div style="background:#7f1d1d33;border:1px solid #991b1b;color:#fca5a5;padding:1rem;border-radius:8px;margin-bottom:1.5rem;">
                    <strong>{{ __('marketing.signup.errors_summary') }}</strong>
                </div>
            @endif

            <form method="POST" action="{{ route('marketing.signup.store') }}" style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:1.75rem;">
                @csrf
                <input type="hidden" name="chosen_plan_id" value="{{ $plan?->id }}">
                <input type="hidden" name="locale" value="{{ app()->getLocale() }}">

                <div style="margin-bottom:1.25rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.signup.org_name') }}</label>
                    <input type="text" name="organization_name" value="{{ old('organization_name') }}" required
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    @error('organization_name')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.signup.workspace_url') }}</label>
                    <div style="display:flex;align-items:stretch;background:#0f172a;border:1px solid #334155;border-radius:8px;overflow:hidden;">
                        <input type="text" id="subdomain-input" name="chosen_subdomain" value="{{ old('chosen_subdomain') }}" required
                            placeholder="acme"
                            style="flex:1;background:transparent;border:0;color:#e2e8f0;padding:.625rem .75rem;font-size:.95rem;outline:none;">
                        <span style="background:#334155;color:#94a3b8;padding:.625rem .75rem;font-size:.9rem;">.{{ request()->getHost() }}</span>
                    </div>
                    <p id="subdomain-status" style="font-size:.825rem;margin-top:.25rem;min-height:1.2em;"></p>
                    @error('chosen_subdomain')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.signup.your_name') }}</label>
                    <input type="text" name="admin_name" value="{{ old('admin_name') }}" required
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    @error('admin_name')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.signup.work_email') }}</label>
                    <input type="email" name="admin_email" value="{{ old('admin_email') }}" required
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    @error('admin_email')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <div style="margin-bottom:1.5rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.signup.phone') }} <span style="color:#64748b;font-weight:400;">{{ __('marketing.signup.phone_optional') }}</span></label>
                    <input type="tel" name="admin_phone" value="{{ old('admin_phone') }}"
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    @error('admin_phone')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <label style="display:flex;align-items:start;gap:.5rem;color:#cbd5e1;font-size:.875rem;margin-bottom:1.5rem;cursor:pointer;">
                    <input type="checkbox" name="terms_accepted" value="1" required style="margin-top:.2rem;">
                    <span>{{ __('marketing.signup.terms') }}</span>
                </label>
                @error('terms_accepted')<p style="color:#fca5a5;font-size:.825rem;margin:-1rem 0 1rem;">{{ $message }}</p>@enderror

                <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">
                    {{ __('marketing.signup.submit') }}
                </button>
            </form>
        </div>
    </section>

    @push('scripts')
    <script>
        (function () {
            const input = document.getElementById('subdomain-input');
            const status = document.getElementById('subdomain-status');
            if (!input || !status) return;
            let timer = null;
            const check = async () => {
                const value = input.value.trim().toLowerCase();
                if (value.length < 3) {
                    status.textContent = '';
                    status.style.color = '';
                    return;
                }
                try {
                    const res = await fetch('{{ route('marketing.signup.check-subdomain') }}?value=' + encodeURIComponent(value));
                    const data = await res.json();
                    status.textContent = data.message || '';
                    status.style.color = data.available ? '#34d399' : '#fca5a5';
                } catch (e) {
                    status.textContent = '';
                }
            };
            input.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(check, 300);
            });
        })();
    </script>
    @endpush
@endsection
