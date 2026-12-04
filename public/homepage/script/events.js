import { api } from "./api.js";
import { ROUTES, CATEGORIES } from "./config.js";
import { h, withIcon, safeUrl, parseDate, dayMonth, longWhen, brl, toast, stateBox, errorStateBox, skeletons } from "./utils.js";

const box = () => document.getElementById("events");
const catLabel = (slug) => CATEGORIES.find((c) => c.slug === slug)?.label || slug || "Evento";
const localEventImages = [
  "/img/events/optimized/event-show.jpg",
  "/img/events/optimized/event-dj.jpg",
  "/img/events/optimized/event-live.jpg",
  "/img/events/optimized/event-conference.jpg"
];
export const fallbackImage = (id) => {
  const hash = [...String(id ?? "")].reduce((value, char) => (value * 31 + char.charCodeAt(0)) >>> 0, 0);
  return localEventImages[hash % localEventImages.length];
};
let token = 0; // descarta respostas antigas (corrida entre buscas rápidas)

export const buyable = (all) =>
  all.filter((e) => e?.id != null && e.titulo && !["cancelado", "esgotado", "encerrado"].includes(String(e.status || "").toLowerCase()));

export function card(ev) {
  const d = parseDate(ev.inicio);
  const go = () => (location.href = ROUTES.evento(ev.id));
  const fav = h("button", { class: "fav", type: "button", "aria-pressed": String(!!ev.favorito), "aria-label": `Favoritar ${ev.titulo}`,
    onclick: (e) => { e.stopPropagation(); toggleFav(ev, fav); } });
  fav.append(withIcon("heart"));
  const img = safeUrl(ev.imagem_url) || fallbackImage(ev.id);
  return h("article", { class: "card" },
    h("div", { class: "card__img" },
      img ? h("img", { src: img, alt: `Imagem de ${ev.titulo}`, loading: "lazy" }) : null,
      fav,
      d ? h("div", { class: "date" }, h("b", {}, dayMonth(d).dia), dayMonth(d).mes) : null),
    h("div", { class: "card__b" },
      h("span", { class: "tag" }, catLabel(ev.categoria)),
      Number(ev.is_demo) === 1 || ev.is_demo === true
        ? h("span", { class: "tag tag--demo" }, "Evento demonstrativo")
        : null,
      h("h3", {}, h("a", { href: ROUTES.evento(ev.id) }, ev.titulo)),
      d ? h("div", { class: "meta" }, withIcon("cal"), " ", longWhen(d)) : null,
      ev.local ? h("div", { class: "meta" }, withIcon("pin"), " ", [ev.local, ev.cidade].filter(Boolean).join(" • ")) : null,
      h("div", { class: "card__f" },
        ev.preco_inicial != null ? h("span", {}, "a partir de ", h("b", {}, brl(ev.preco_inicial))) : h("span"),
        h("a", { class: "btn btn--o", href: ROUTES.evento(ev.id), onclick: (e) => e.stopPropagation() }, "Comprar ingresso"))));
}

async function toggleFav(ev, btn) {
  if (btn.disabled) return;
  const user = window.vhAuth?.user;
  if (!user) { toast("Entre na sua conta para favoritar eventos."); return; }
  const next = btn.getAttribute("aria-pressed") !== "true";
  btn.disabled = true; btn.setAttribute("aria-pressed", String(next)); // otimista
  try { await api.setFavorito(await window.vhAuth.getToken(), ev.id, next); }
  catch { btn.setAttribute("aria-pressed", String(!next)); toast("Não foi possível atualizar o favorito agora."); }
  finally { btn.disabled = false; }
}

export async function loadEvents(filters) {
  const my = ++token, el = box();
  el.replaceChildren(...skeletons(3));
  try {
    const user = window.vhAuth?.user;
    const idToken = user ? await window.vhAuth.getToken() : null;
    const all = await api.eventos(filters, idToken);
    if (my !== token) return;
    // Regra de negócio: nunca oferecer compra de evento cancelado/esgotado/encerrado.
    const list = buyable(all);
    el.replaceChildren(...(list.length ? list.slice(0, 6).map(card)
      : [stateBox(Object.values(filters).some(Boolean) ? "Nenhum evento encontrado para esses filtros." : "Nenhum evento disponível no momento.")]));
  } catch (err) {
    if (my !== token) return;
    console.error("[eventos]", err.kind, err.status, err.message); // detalhe técnico só no console
    el.replaceChildren(errorStateBox(err, () => loadEvents(filters)));
  }
}
