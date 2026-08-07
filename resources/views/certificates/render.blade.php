<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        @font-face {
            font-family: 'NotoSansDevanagari';
            src: url('{{ $fonts['notoSansDevanagariRegular'] }}') format('truetype');
            font-weight: 400;
            font-display: swap;
        }
        @font-face {
            font-family: 'NotoSansDevanagari';
            src: url('{{ $fonts['notoSansDevanagariSemiBold'] }}') format('truetype');
            font-weight: 600;
            font-display: swap;
        }
        @font-face {
            font-family: 'NotoSansLatin';
            src: url('{{ $fonts['notoSansRegular'] }}') format('truetype');
            font-weight: 400;
            font-display: swap;
        }
        @font-face {
            font-family: 'NotoSansLatin';
            src: url('{{ $fonts['notoSansSemiBold'] }}') format('truetype');
            font-weight: 600;
            font-display: swap;
        }

        * {
            box-sizing: border-box;
            -webkit-font-smoothing: antialiased;
            font-kerning: normal;
            font-feature-settings: "liga" 1, "clig" 1;
        }

        html, body {
            margin: 0;
            padding: 0;
            width: {{ $dimensions['width'] }}px;
            height: {{ $dimensions['height'] }}px;
            background: {{ $background_color }};
            color: #1F2937;
            font-family: 'NotoSansDevanagari', 'NotoSansLatin', sans-serif;
            letter-spacing: 0;
            text-rendering: optimizeLegibility;
            word-break: normal;
        }

        body {
            position: relative;
        }

        .certificate {
            position: relative;
            width: 100%;
            height: 100%;
            padding: 64px 96px;
            display: flex;
            flex-direction: column;
            gap: 36px;
            isolation: isolate;
            overflow: hidden;
        }

        .certificate::before {
            content: '';
            position: absolute;
            inset: 0;
            background-color: {{ $background_color }};
            @if ($assets['background'])
                background-image: url('{{ $assets['background'] }}');
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                opacity: 0.9;
            @endif
            z-index: 1;
        }

        .certificate__frame {
            position: absolute;
            inset: 32px;
            border: 5px solid {{ $border_color }};
            border-radius: 28px;
            z-index: 3;
        }

        .certificate__pattern {
            position: absolute;
            left: 112px;
            right: 112px;
            height: 160px;
            border-radius: 56px;
            background: linear-gradient(125deg, var(--pattern-accent-soft) 0%, transparent 60%), linear-gradient(320deg, var(--pattern-accent) 0%, transparent 65%);
            opacity: 0.22;
            z-index: 2;
            pointer-events: none;
            mix-blend-mode: multiply;
        }

        .certificate__pattern--top {
            top: 118px;
        }

        .certificate__pattern--bottom {
            bottom: 118px;
            transform: scaleX(-1);
        }

        .certificate--pattern-ribbon-crest .certificate__pattern {
            background: linear-gradient(135deg, var(--pattern-accent-soft) 0%, transparent 58%), radial-gradient(120% 70% at 12% 18%, var(--pattern-accent) 0%, transparent 72%);
        }

        .certificate__content {
            position: relative;
            z-index: 4;
            display: flex;
            flex-direction: column;
            gap: 36px;
            height: 100%;
        }

        .certificate__header {
            display: grid;
            grid-template-columns: 1.05fr 1fr 1.05fr;
            align-items: start;
            text-align: center;
            gap: 32px;
        }

        .certificate__header-left,
        .certificate__header-right {
            text-align: left;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .certificate__header-right {
            align-items: flex-end;
            text-align: right;
        }

        .certificate__header-left h2,
        .certificate__header-right h2 {
            margin: 0;
            font-size: 28px;
            font-weight: 600;
            color: #8B1E3F;
        }

        .certificate__header-left p,
        .certificate__header-right p {
            margin: 0;
            font-size: 18px;
            color: #4B5563;
        }

        .certificate__header-center {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .certificate__header-center h1 {
            margin: 0;
            font-size: 48px;
            font-weight: 600;
            color: #8B1E3F;
        }

        .certificate__header-center span {
            font-family: 'NotoSansLatin', sans-serif;
            font-size: 28px;
            letter-spacing: 0.2em;
            color: #374151;
        }

        .certificate__header-center p {
            margin: 0;
            font-size: 20px;
            color: #4B5563;
        }

        .certificate__logo {
            width: 140px;
            height: 140px;
            object-fit: contain;
        }

        .certificate__title {
            text-align: center;
        }

        .certificate__title h2 {
            margin: 0;
            font-size: clamp(56px, 6vw, {{ max(48, $title['size']) }}px);
            font-weight: 600;
            line-height: 1.1;
            background-image: linear-gradient(90deg, {{ implode(', ', $title['gradient']) }});
            color: transparent;
            -webkit-background-clip: text;
            background-clip: text;
        }

        .certificate__fields {
            display: flex;
            flex-direction: column;
            gap: 24px;
            padding: 0 96px;
        }

        .certificate__field {
            display: grid;
            grid-template-columns: 360px 1fr;
            gap: 28px;
            align-items: center;
            position: relative;
            padding-bottom: 12px;
        }

        .certificate__field::after {
            content: '';
            position: absolute;
            left: 360px;
            right: 0;
            bottom: 0;
            border-bottom: 2px dotted rgba(156, 163, 175, 0.9);
        }

        .certificate__field-label {
            font-size: 24px;
            font-weight: 600;
            color: #1F2937;
            display: flex;
            gap: 12px;
            align-items: baseline;
        }

        .certificate__field-value {
            font-size: 26px;
            color: #111827;
            line-height: 1.5;
            min-height: 32px;
        }

        .certificate__statement {
            max-width: 960px;
            margin: 0 auto;
            font-size: 24px;
            color: #374151;
            line-height: 1.6;
            text-align: {{ $statement['alignment'] === 'left' ? 'left' : ($statement['alignment'] === 'right' ? 'right' : 'center') }};
        }

        .certificate__footer {
            margin-top: auto;
            padding: 0 96px 48px;
            display: flex;
            flex-direction: column;
            gap: 32px;
        }

        .certificate__footer-divider {
            border: none;
            border-top: 4px solid {{ $footer['divider_color'] }};
            margin: 0;
        }

        .certificate__signatures {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 32px;
            align-items: flex-end;
            text-align: center;
        }

        .certificate__signatures-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
        }

        .certificate__signatures-item img {
            width: 240px;
            height: 120px;
            object-fit: contain;
        }

        .certificate__signatures-item--seal img {
            width: 200px;
            height: 200px;
        }

        .certificate__signature-line {
            display: block;
            width: 100%;
            max-width: 320px;
            height: 2px;
            background: rgba(17, 24, 39, 0.18);
        }

        .certificate__signatures-item--seal .certificate__signature-line {
            display: none;
        }

        .certificate__signature-label {
            font-size: 16px;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #374151;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="certificate certificate--pattern-{{ $pattern['variant'] }}" style="--pattern-accent: {{ $pattern['accent'] }}; --pattern-accent-soft: {{ $pattern['accent_soft'] }};">
        <div class="certificate__frame"></div>
        <div class="certificate__pattern certificate__pattern--top"></div>
        <div class="certificate__pattern certificate__pattern--bottom"></div>
        <div class="certificate__content">
            <header class="certificate__header">
                <div class="certificate__header-left">
                    @if($header['left']['title'])
                        <h2>{{ $header['left']['title'] }}</h2>
                    @endif
                    @if($header['left']['subtitle'])
                        <p>{{ $header['left']['subtitle'] }}</p>
                    @endif
                </div>
                <div class="certificate__header-center">
                    @if($header['center']['heading_ne'])
                        <h1>{{ $header['center']['heading_ne'] }}</h1>
                    @endif
                    @if($header['center']['heading_en'])
                        <span>{{ mb_strtoupper($header['center']['heading_en']) }}</span>
                    @endif
                    @if($header['center']['tagline'])
                        <p>{{ $header['center']['tagline'] }}</p>
                    @endif
                </div>
                <div class="certificate__header-right">
                    @if($assets['logo'])
                        <img class="certificate__logo" src="{{ $assets['logo'] }}" alt="Logo">
                    @endif
                </div>
            </header>

            <section class="certificate__title">
                <h2>{{ $title['text'] ?: $title['fallback'] }}</h2>
            </section>

            <section class="certificate__fields">
                @foreach($fields as $field)
                    <div class="certificate__field">
                        <div class="certificate__field-label">{{ $field['label'] }} :</div>
                        <div class="certificate__field-value">{{ $field['display'] }}</div>
                    </div>
                @endforeach
            </section>

            @if($statement['text'])
                <section class="certificate__statement">
                    {{ $statement['text'] }}
                </section>
            @endif

            <footer class="certificate__footer">
                <hr class="certificate__footer-divider">
                <div class="certificate__signatures">
                    @foreach ($footer['signatories'] as $signatory)
                        <div class="certificate__signatures-item{{ $signatory['variant'] === 'seal' ? ' certificate__signatures-item--seal' : '' }}">
                            @if($signatory['asset'])
                                <img src="{{ $signatory['asset'] }}" alt="Signature {{ ucfirst($signatory['key']) }}">
                            @endif
                            @if($signatory['variant'] !== 'seal')
                                <span class="certificate__signature-line"></span>
                            @endif
                            <span class="certificate__signature-label">{{ $signatory['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </footer>
        </div>
    </div>
</body>
</html>
