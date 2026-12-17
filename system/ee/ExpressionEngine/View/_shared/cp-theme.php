<script>
    // Keep the original page-load value available to add-ons, even when a default is configured.
    var currentTheme = null;

    // Resolve the preference before painting the login page, CP or iframe.
    window.EETheme = (function () {
        try {
            currentTheme = localStorage.getItem('theme');
        } catch (e) {
            // Use the configured default when storage is blocked.
        }

        var preference = currentTheme || document.body.dataset.theme;
        var darkScheme;

        function systemTheme() {
            if (!darkScheme && window.matchMedia) {
                darkScheme = window.matchMedia('(prefers-color-scheme: dark)');
                if (darkScheme.addEventListener) {
                    darkScheme.addEventListener('change', onSystemChange);
                } else if (darkScheme.addListener) {
                    darkScheme.addListener(onSystemChange);
                }
            }

            return darkScheme && darkScheme.matches ? 'dark' : 'light';
        }

        function applyTheme() {
            var theme = preference === 'auto' ? systemTheme() : preference;
            if (theme && theme !== document.body.dataset.theme) {
                document.body.dataset.theme = theme;
                document.dispatchEvent(new Event('ee:themechange'));
            }
        }

        function onSystemChange() {
            if (preference === 'auto') {
                applyTheme();
            }
        }

        applyTheme();

        return {
            getPreference: function () {
                return preference || 'light';
            },
            setPreference: function (theme) {
                preference = theme;
                applyTheme();
                try {
                    localStorage.setItem('theme', theme);
                } catch (e) {
                    // The selection still applies to this page.
                }
            }
        };
    }());
</script>
