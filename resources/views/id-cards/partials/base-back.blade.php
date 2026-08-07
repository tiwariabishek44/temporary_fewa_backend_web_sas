{{-- Base back template for ID cards - CR80 standard (1012x638px) --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
@font-face { font-family: 'NotoSans'; src: url('{{ $fonts["notoSansRegular"] ?? "" }}') format('truetype'); font-weight: 400; }
@font-face { font-family: 'NotoSans'; src: url('{{ $fonts["notoSansSemiBold"] ?? "" }}') format('truetype'); font-weight: 600; }

* { margin: 0; padding: 0; box-sizing: border-box; }
body { width: {{ $dimensions['width'] }}px; height: {{ $dimensions['height'] }}px; overflow: hidden; font-family: 'NotoSans', 'Noto Sans', Arial, sans-serif; }

.card {
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    position: relative;
    overflow: hidden;
    @yield('card-style')
}

.card-inner {
    position: relative;
    width: 100%;
    height: 100%;
    padding: 30px 36px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    z-index: 2;
}

@yield('extra-styles')
</style>
</head>
<body>
<div class="card">
    @yield('background-elements')
    <div class="card-inner">
        @yield('content')
    </div>
</div>
</body>
</html>
