const P = {
  search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
  bell: '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  heart: '<path d="M12 20s-8-5-8-11a4.5 4.5 0 0 1 8-2.5A4.5 4.5 0 0 1 20 9c0 6-8 11-8 11z"/>',
  ticket: '<path d="M3 9a2 2 0 0 0 0 6v3h18v-3a2 2 0 0 1 0-6V6H3z"/><path d="M13 6v12" stroke-dasharray="2 2"/>',
  qr: '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3M21 14v7h-4"/>',
  music: '<path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>',
  star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
  disc: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2"/>',
  mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
  globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
  pin: '<path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2"/>',
  cal: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  alert: '<path d="M12 3 2.8 19a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3L12 3z"/><path d="M12 9v4m0 4h.01"/>',
  ig: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/>',
  tt: '<path d="M14 3v11a4 4 0 1 1-4-4M14 3c0 3 2 5 5 5"/>',
  yt: '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z"/>'
};
export const icon = (n) => `<svg viewBox="0 0 24 24" aria-hidden="true">${P[n] || ""}</svg>`;
export const paintIcons = (root = document) =>
  root.querySelectorAll("[data-icon]").forEach((e) => { if (!e.firstChild) e.innerHTML = icon(e.dataset.icon); });

/* Criação segura de DOM: nunca usa innerHTML com dados vindos da API (evita XSS). */
export function h(tag, attrs = {}, ...kids) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v == null || v === false) continue;
    if (k === "class") e.className = v;
    else if (k.startsWith("on")) e.addEventListener(k.slice(2), v);
    else e.setAttribute(k, v === true ? "" : v);
  }
  kids.flat().forEach((c) => c != null && e.append(c.nodeType ? c : document.createTextNode(c)));
  return e;
}
export const withIcon = (n, cls = "") => { const s = h("span", { class: cls }); s.innerHTML = icon(n); return s; };

export const safeUrl = (u) => (typeof u === "string" &&
  (/^(https?:\/\/|\/|[\w.-]+\/)/i.test(u) || /^data:image\/svg\+xml;base64,[A-Za-z0-9+/=]+$/i.test(u)) &&
  !/^javascript:/i.test(u) ? u : "");

const MESES = ["JAN","FEV","MAR","ABR","MAI","JUN","JUL","AGO","SET","OUT","NOV","DEZ"];
const DIAS = ["Dom","Seg","Ter","Qua","Qui","Sex","Sáb"];
export const parseDate = (s) => { const d = new Date(s); return isNaN(d) ? null : d; };
export const dayMonth = (d) => ({ dia: String(d.getDate()).padStart(2, "0"), mes: MESES[d.getMonth()] });
export const longWhen = (d) =>
  `${DIAS[d.getDay()]}, ${d.getDate()} ${MESES[d.getMonth()].toLowerCase()} • ${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
export const brl = (n) => (Number.isFinite(+n) ? (+n).toLocaleString("pt-BR", { style: "currency", currency: "BRL", minimumFractionDigits: 0 }) : "");

export function toast(msg) {
  const t = h("div", { class: "toast" }, msg);
  document.getElementById("toasts")?.append(t);
  setTimeout(() => t.remove(), 3800);
}

/* Estado visual padrão (vazio / erro) com botão opcional. */
export const stateBox = (msg, actionLabel, onAction) =>
  h("div", { class: "state" }, h("p", {}, msg),
    actionLabel ? h("button", { class: "btn btn--o", type: "button", onclick: onAction }, actionLabel) : null);
const errorMessage = (err) => {
  if (err?.kind === "network") return "Sem conexão com o servidor. Verifique a internet e tente novamente.";
  if (err?.status >= 500) return `Servidor indisponível (HTTP ${err.status}). Tente novamente em instantes.`;
  if (err?.kind === "invalid" && err?.status === 404) return "Servidor indisponível: endpoint não encontrado (HTTP 404).";
  if (err?.kind === "http") return `A API retornou um erro HTTP ${err.status || "inesperado"}.`;
  return `Resposta inválida do servidor${err?.status ? ` (HTTP ${err.status})` : ""}.`;
};
export const errorStateBox = (err, onRetry) =>
  h("div", { class: "state error-state", role: "alert" },
    withIcon("alert", "error-icon"),
    h("p", {}, errorMessage(err)),
    h("button", { class: "btn btn--o", type: "button", onclick: onRetry }, "Tentar novamente"));
export const skeletons = (n) => Array.from({ length: n }, () => h("div", { class: "skel", "aria-hidden": "true" }));
