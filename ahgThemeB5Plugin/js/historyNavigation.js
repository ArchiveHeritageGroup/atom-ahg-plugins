// Back links without inline JavaScript (ported from AtoM upstream #2233).
// A javascript:history.go(-1) href is blocked by the Content Security Policy,
// so back links carry data-action="back" and this handler does the work.
// Without history (a fresh tab) it follows data-fallback-url instead.
(($) => {
  "use strict";

  $(() => {
    document.querySelectorAll('[data-action="back"]').forEach(function (el) {
      el.addEventListener("click", function (e) {
        e.preventDefault();

        if (window.history.length > 1) {
          window.history.back();
          return;
        }

        const fallbackUrl = el.getAttribute("data-fallback-url");
        if (fallbackUrl) {
          window.location.href = fallbackUrl;
        }
      });
    });
  });
})(jQuery);
