import { h } from "./utils.js";

/* Splash de boas-vindas: aparece 1x por sessão, some sozinho (fade) ou ao toque/tecla. */
export function showWelcome() {
  try { if (sessionStorage.getItem("vh_welcome")) return; sessionStorage.setItem("vh_welcome", "1"); } catch {}
  const reduce = matchMedia("(prefers-reduced-motion: reduce)").matches;
  const nameEl = h("p", { class: "welcome__n" }, "Bem-vindo ao Verve Hall");
  const el = h("div", { class: "welcome", role: "dialog", "aria-label": "Boas-vindas", tabindex: "0" },
    h("div", { class: "welcome__in" },
      h("span", { class: "logo__sq welcome__sq" }, "VH"),
      h("p", { class: "welcome__k" }, "VERVE HALL"),
      h("h1", {}, "Welcome"), nameEl,
      h("p", { class: "welcome__t" }, "Toque para continuar")));
  document.body.append(el);
  document.body.style.overflow = "hidden";
  el.focus({ preventScroll: true });

  window.vhAuth.ready.then((u) => {
    const nome = u?.displayName?.split(" ")[0] || u?.email?.split("@")[0];
    if (nome) nameEl.textContent = `Bem-vindo de volta, ${nome}`;
  });

  let done = false;
  const close = () => {
    if (done) return; done = true;
    el.classList.add("out"); document.body.style.overflow = "";
    setTimeout(() => el.remove(), reduce ? 0 : 900);
  };
  ["click", "keydown", "touchstart"].forEach((ev) => el.addEventListener(ev, close, { passive: true }));
  setTimeout(close, reduce ? 1500 : 3400);
}
