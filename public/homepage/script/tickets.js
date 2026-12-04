import { api } from "./api.js";
import { ROUTES } from "./config.js";
import { h, safeUrl, parseDate, longWhen, stateBox, errorStateBox } from "./utils.js";

export function ticketCard(t) {
  const d = parseDate(t.inicio), img = safeUrl(t.imagem_url), qr = safeUrl(t.qr_url); // QR só se o backend autorizar
  const statusLabels = { valido: "Ingresso confirmado", pendente: "Pagamento pendente", usado: "Ingresso utilizado", cancelado: "Ingresso cancelado" };
  return h("article", { class: "tk" },
    img ? h("img", { src: img, alt: `Imagem de ${t.titulo}` }) : h("div", { class: "tk__ph" }),
    h("div", { class: "tk__i" },
      h("img", { class: "tk__logo", src: "/img/verve-hall-logo-dark.png", srcset: "/img/verve-hall-logo-dark.png 1x, /img/verve-hall-logo-dark@2x.png 2x", width: "88", height: "48", alt: "Verve Hall" }),
      h("span", { class: `ticket-status ticket-status--${t.status || "pendente"}` }, statusLabels[t.status] || "Status indisponível"),
      h("h3", {}, t.titulo),
      d ? h("span", {}, longWhen(d)) : null,
      t.local ? h("span", {}, t.local) : null,
      t.evento_id != null ? h("a", { href: ROUTES.evento(t.evento_id), class: "link" }, "Ver evento →") : null),
    qr ? h("img", { class: "tk__qr", src: qr, alt: `QR Code do ingresso ${t.codigo || ""}` }) : null);
}

export async function loadTickets() {
  const el = document.getElementById("tickets");
  if (!window.vhAuth?.user) {
    el.replaceChildren(stateBox("Entre na sua conta para consultar seus ingressos.", "Entrar", () => (location.href = ROUTES.login)));
    return;
  }
  el.replaceChildren(h("div", { class: "skel", style: "height:100px" }));
  try {
    const [t] = await api.ingressos(await window.vhAuth.getToken(), 1);
    el.replaceChildren(t ? ticketCard(t) : stateBox("Você ainda não tem ingressos.", "Explorar eventos", () => (location.hash = "#/eventos")));
  } catch (err) {
    console.error("[ingressos]", err.kind, err.status, err.message);
    el.replaceChildren(errorStateBox(err, loadTickets));
  }
}
