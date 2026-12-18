(function () {
  'use strict';

  const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

  window.CrmGaz = {
    toLatinDigits(str) {
      return String(str ?? '')
        .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
        .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
    },

    toPersianDigits(val) {
      return String(val ?? '').replace(/\d/g, (d) => PERSIAN_DIGITS[Number(d)]);
    },

    formatNumber(val, persian = true) {
      const n = Math.round(Number(val) || 0);
      const formatted = n.toLocaleString('en-US');
      return persian ? this.toPersianDigits(formatted) : formatted;
    },

    parseNumber(val) {
      const latin = this.toLatinDigits(val).replace(/[^\d.-]/g, '');
      const n = Number(latin);
      return Number.isFinite(n) ? n : 0;
    },

    applyTheme(mode, palette) {
      const root = document.documentElement;
      if (palette) {
        root.setAttribute('data-theme', palette);
      }
      if (mode) {
        root.setAttribute('data-mode', mode);
        const isDark =
          mode === 'dark' ||
          (mode === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        root.classList.toggle('dark', isDark);
      }
    },

    async toggleDarkMode(persistUrl, csrfToken) {
      const root = document.documentElement;
      const nextMode = root.classList.contains('dark') ? 'light' : 'dark';
      this.applyTheme(nextMode);
      try {
        localStorage.setItem('crmgaz_theme_mode', nextMode);
      } catch (_) {}

      if (persistUrl && csrfToken) {
        try {
          await fetch(persistUrl, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfToken,
              Accept: 'application/json',
            },
            body: JSON.stringify({ theme_mode: nextMode }),
          });
        } catch (_) {}
      }
      return nextMode;
    },

    previewPalette(palette) {
      this.applyTheme(null, palette);
    },
  };

  // Sync live OS theme changes when mode is "system"
  if (window.matchMedia) {
    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const onChange = () => {
      if (document.documentElement.getAttribute('data-mode') === 'system') {
        window.CrmGaz.applyTheme('system');
      }
    };
    if (mq.addEventListener) {
      mq.addEventListener('change', onChange);
    }
  }
})();
