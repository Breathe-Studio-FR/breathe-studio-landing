/* Breathe Studio — Core Scripts */

/* ---------- Theme ---------- */
function initTheme() {
  const root = document.documentElement;
  const btn = document.getElementById("theme-toggle");
  const sun = btn?.querySelector(".icon-sun");
  const moon = btn?.querySelector(".icon-moon");
  const metaTheme = document.querySelector('meta[name="theme-color"]');

  const sync = () => {
    const dark = root.classList.contains("dark");
    if (sun) sun.hidden = dark;
    if (moon) moon.hidden = !dark;
    if (btn) {
      btn.setAttribute(
        "aria-label",
        dark ? "Activer le mode clair" : "Activer le mode sombre",
      );
    }
    if (metaTheme) {
      metaTheme.setAttribute("content", dark ? "#16181d" : "#fdfdfd");
    }
  };

  // Synchronisation initiale
  const saved = localStorage.getItem("breathe-theme");
  const prefersDark = window.matchMedia("(prefers-color-scheme: dark)").matches;
  if (saved === "dark" || (!saved && prefersDark)) {
    root.classList.add("dark");
  } else if (saved === "light") {
    root.classList.remove("dark");
  }
  sync();

  btn?.addEventListener("click", () => {
    const next = root.classList.contains("dark") ? "light" : "dark";
    root.classList.toggle("dark", next === "dark");
    localStorage.setItem("breathe-theme", next);
    sync();
  });

  // Écoute du changement de préférence système si l'utilisateur n'a pas forcé de thème
  window
    .matchMedia("(prefers-color-scheme: dark)")
    .addEventListener("change", (e) => {
      if (!localStorage.getItem("breathe-theme")) {
        root.classList.toggle("dark", e.matches);
        sync();
      }
    });
}

/* ---------- Reveal on Scroll ---------- */
function initReveal() {
  const els = document.querySelectorAll(".reveal");
  if (!els.length) return;

  if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
    els.forEach((el) => el.classList.add("is-visible"));
    return;
  }

  const io = new IntersectionObserver(
    (entries) => {
      for (const e of entries) {
        if (e.isIntersecting) {
          e.target.classList.add("is-visible");
          io.unobserve(e.target);
        }
      }
    },
    { threshold: 0.15, rootMargin: "0px 0px -8% 0px" },
  );

  els.forEach((el) => io.observe(el));

  // Sync check for above-the-fold before js-ready hides non-visible reveals
  els.forEach((el) => {
    const r = el.getBoundingClientRect();
    if (r.top < window.innerHeight * 0.95 && r.bottom > 0) {
      el.classList.add("is-visible");
      io.unobserve(el);
    }
  });
}

/* ---------- Hero title entrance and gentle drift ---------- */
function initHeroAnimation() {
  const gsap = window.gsap;
  const lines = document.querySelectorAll(".hero__title span");
  if (
    !gsap ||
    !lines.length ||
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  ) {
    return;
  }

  gsap.fromTo(
    lines,
    { x: (index) => (index % 2 === 0 ? -100 : 100), opacity: 0 },
    {
      x: 0,
      opacity: 1,
      duration: 1.15,
      stagger: 0.09,
      ease: "power3.out",
      onComplete: () => {
        const drift = [
          { distance: 8, duration: 5.8, delay: 0.35, pause: 0.7 },
          { distance: -14, duration: 4.1, delay: 1.15, pause: 0.2 },
          { distance: 11, duration: 6.7, delay: 0.05, pause: 1.4 },
          { distance: -7, duration: 4.8, delay: 1.8, pause: 0.45 },
        ];

        lines.forEach((line, index) => {
          const movement = drift[index % drift.length];
          gsap.to(line, {
            x: movement.distance,
            duration: movement.duration,
            delay: movement.delay,
            ease: "sine.inOut",
            yoyo: true,
            repeat: -1,
            repeatDelay: movement.pause,
          });
        });
      },
    },
  );
}

/* ---------- Soft motion for supporting titles ---------- */
function initSoftTitleAnimation() {
  const gsap = window.gsap;
  const titles = document.querySelectorAll(
    ".about__title .title-line, .footer__cta h2 .title-line",
  );
  if (
    !gsap ||
    !titles.length ||
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  ) {
    return;
  }

  titles.forEach((title, index) => {
    gsap.fromTo(
      title,
      { x: index % 2 === 0 ? -28 : 28, opacity: 0 },
      {
        x: 0,
        opacity: 1,
        duration: 1.35,
        delay: index * 0.12,
        ease: "power2.out",
        onComplete: () => {
          gsap.to(title, {
            x: index % 2 === 0 ? 3 : -3,
            duration: 7 + index * 0.8,
            delay: 0.6 + index * 0.35,
            ease: "sine.inOut",
            yoyo: true,
            repeat: -1,
            repeatDelay: 1.5 + index * 0.4,
          });
        },
      },
    );
  });
}

/* ---------- Project grid visual ---------- */
function initProjectGrids() {
  document.querySelectorAll(".visual-grid").forEach((grid) => {
    for (let i = 0; i < 36; i++) {
      const cell = document.createElement("span");
      if ((i * 7) % 5 === 0) cell.classList.add("fill-a");
      if ((i * 3) % 11 === 0) cell.classList.add("fill-b");
      grid.appendChild(cell);
    }
  });
}

/* ---------- Subtle pointer follow ---------- */
function initPointerFollow() {
  if (!window.matchMedia("(pointer: fine)").matches) return;

  const dot = document.createElement("span");
  const ring = document.createElement("span");
  dot.className = "pointer-follow__dot";
  ring.className = "pointer-follow__ring";
  dot.setAttribute("aria-hidden", "true");
  ring.setAttribute("aria-hidden", "true");
  document.body.append(dot, ring);

  let targetX = -100;
  let targetY = -100;
  let ringX = targetX;
  let ringY = targetY;
  let frame = 0;

  const render = () => {
    ringX += (targetX - ringX) * 0.14;
    ringY += (targetY - ringY) * 0.14;
    dot.style.transform = `translate3d(${targetX}px, ${targetY}px, 0)`;
    ring.style.transform = `translate3d(${ringX}px, ${ringY}px, 0)`;
    frame = requestAnimationFrame(render);
  };

  const move = (event) => {
    targetX = event.clientX;
    targetY = event.clientY;
    document.body.classList.add("has-pointer-follow");
  };

  const leave = () => {
    document.body.classList.remove("has-pointer-follow");
  };

  window.addEventListener("pointermove", move, { passive: true });
  window.addEventListener("pointerleave", leave);
  render();

  window.addEventListener("pagehide", () => {
    cancelAnimationFrame(frame);
  }, { once: true });
}

/* ---------- Contact panel & Form Submission ---------- */
function initContact() {
  const panel = document.getElementById("contact-panel");
  const backdrop = document.getElementById("contact-backdrop");
  const formView = document.getElementById("contact-form-view");
  const sentView = document.getElementById("contact-sent-view");
  const form = document.getElementById("contact-form");
  const statusEl = document.getElementById("contact-form-status");
  const submitBtn = document.getElementById("contact-submit");
  const submitLabel = document.getElementById("contact-submit-label");
  if (!panel || !backdrop) return;

  const setError = (message) => {
    if (!statusEl) return;
    if (message) {
      statusEl.textContent = message;
      statusEl.hidden = false;
    } else {
      statusEl.textContent = "";
      statusEl.hidden = true;
    }
  };

  const open = () => {
    if (sentView && !sentView.hidden) {
      sentView.hidden = true;
      if (formView) formView.hidden = false;
    }
    setError("");
    panel.classList.add("is-open");
    backdrop.classList.add("is-open");
    panel.setAttribute("aria-hidden", "false");
    backdrop.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
  };

  const close = () => {
    panel.classList.remove("is-open");
    backdrop.classList.remove("is-open");
    panel.setAttribute("aria-hidden", "true");
    backdrop.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
  };

  document.querySelectorAll("[data-open-contact]").forEach((el) => {
    el.addEventListener("click", (e) => {
      e.preventDefault();
      open();
    });
  });

  document.getElementById("contact-close")?.addEventListener("click", close);
  document.getElementById("contact-back")?.addEventListener("click", close);
  backdrop.addEventListener("click", close);

  window.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && panel.classList.contains("is-open")) close();
  });

  form?.addEventListener("submit", async (e) => {
    e.preventDefault();
    setError("");

    const formData = new FormData(form);
    const payload = {
      name: String(formData.get("name") || "").trim(),
      email: String(formData.get("email") || "").trim(),
      budget: String(formData.get("budget") || "").trim(),
      message: String(formData.get("message") || "").trim(),
      website: String(formData.get("website") || "").trim(),
    };

    if (submitBtn) submitBtn.disabled = true;
    if (submitLabel) submitLabel.textContent = "Envoi en cours…";

    try {
      const response = await fetch("/api/contact.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify(payload),
      });

      const data = await response.json().catch(() => null);

      if (response.ok && data?.ok) {
        form.reset();
        if (formView) formView.hidden = true;
        if (sentView) sentView.hidden = false;
      } else {
        setError(
          data?.error ||
            "L'envoi n'a pas abouti. Vous pouvez réessayer ou écrire directement à contact@breathe-studio.fr.",
        );
      }
    } catch (_) {
      setError(
        "Impossible de joindre le serveur pour le moment. Vous pouvez écrire directement à contact@breathe-studio.fr.",
      );
    } finally {
      if (submitBtn) submitBtn.disabled = false;
      if (submitLabel) submitLabel.textContent = "Envoyer le message";
    }
  });
}

/* ---------- Boot ---------- */
initTheme();
initReveal();
document.documentElement.classList.add("js-ready");
initProjectGrids();
initPointerFollow();
initContact();
initHeroAnimation();
initSoftTitleAnimation();
