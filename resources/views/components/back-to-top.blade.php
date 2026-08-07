<button id="back-to-top" class="back-to-top" aria-label="{{ __('common.back_to_top') }}">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
        class="w-6 h-6">
        <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"></path>
    </svg>
</button>

<script>
    (function() {
        const backToTop = document.getElementById('back-to-top');
        const mainHeader = document.getElementById('main-header');

        if (!backToTop) return;

        // Show/hide back to top button
        function toggleBackToTop() {
            if (window.scrollY > 300) {
                backToTop.classList.add('show');
            } else {
                backToTop.classList.remove('show');
            }
        }

        // Add shadow to header on scroll
        function toggleHeaderShadow() {
            if (mainHeader) {
                if (window.scrollY > 10) {
                    mainHeader.classList.add('shadow-md');
                } else {
                    mainHeader.classList.remove('shadow-md');
                }
            }
        }

        // Scroll to top smoothly
        backToTop.addEventListener('click', function() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });

        // Check on scroll
        window.addEventListener('scroll', function() {
            toggleBackToTop();
            toggleHeaderShadow();
        }, {
            passive: true
        });

        // Initial check
        toggleBackToTop();
        toggleHeaderShadow();

        // Scroll animation observer
        if ('IntersectionObserver' in window) {
            const observerOptions = {
                root: null,
                rootMargin: '0px',
                threshold: 0.1
            };

            const observer = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                    }
                });
            }, observerOptions);

            // Observe elements with scroll animation classes
            document.querySelectorAll('.scroll-fade-in, .stagger-fade-in').forEach(function(element) {
                observer.observe(element);
            });
        }
    })();
</script>
