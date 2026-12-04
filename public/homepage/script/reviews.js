import { api } from "./api.js";
import { h, safeUrl, stateBox, skeletons } from "./utils.js";

const box = () => document.getElementById("reviews");

export function card(r) {
  const nota = Math.max(0, Math.min(5, Math.round(+r.nota || 0)));
  const av = safeUrl(r.avatar_url), nome = r.autor || "Cliente";
  return h("article", { class: "card rv" },
    h("div", { class: "stars", role: "img", "aria-label": `${nota} de 5 estrelas` }, "★".repeat(nota) + "☆".repeat(5 - nota)),
    h("p", {}, `“${r.comentario}”`),
    h("div", { class: "rv__u" },
      av ? h("img", { class: "avatar", src: av, alt: "", width: 26, height: 26 }) : h("span", { class: "avatar" }, nome[0].toUpperCase()),
      h("div", {}, nome, r.verificada ? h("small", {}, "Visitante verificado") : null)));
}

export async function loadReviews() {
  const el = box();
  el.replaceChildren(...skeletons(3));
  try {
    const list = (await api.avaliacoes()).filter((r) => r?.comentario);
    el.replaceChildren(...(list.length ? list.slice(0, 3).map(card) : [stateBox("Ainda não há avaliações. Seja o primeiro a compartilhar sua experiência!")]));
  } catch (err) {
    console.error("[avaliacoes]", err.kind, err.status, err.message);
    el.replaceChildren(stateBox("Não foi possível carregar as avaliações agora.", "Tentar novamente", loadReviews));
  }
}
