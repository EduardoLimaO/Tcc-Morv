import { ROUTES, SOCIAL, CATEGORIES } from "./config.js";
import { h, withIcon, paintIcons, toast } from "./utils.js";
import { loadEvents } from "./events.js";
import { loadTickets } from "./tickets.js";
import { loadReviews } from "./reviews.js";
import { render } from "./pages.js";
import { showWelcome } from "./welcome.js";

const $ = (id) => document.getElementById(id);
const filters = { q: "", data: "", categoria: "" };

/* ---------- Filtros <-> URL ---------- */
function readUrl() {
  const p = new URLSearchParams(location.search);
  filters.q = (p.get("q") || "").trim().slice(0, 80);
  filters.data = /^\d{4}-\d{2}-\d{2}$/.test(p.get("data") || "") ? p.get("data") : "";
  const c = p.get("categoria") || "";
  filters.categoria = CATEGORIES.some((x) => x.slug === c) ? c : "";
}
function writeUrl() {
  const p = new URLSearchParams();
  Object.entries(filters).forEach(([k, v]) => v && p.set(k, v));
  history.replaceState(null, "", p.toString() ? `?${p}${location.hash}` : location.pathname + location.hash);
}
function syncUi() {
  $("fQ").value = filters.q; $("fDate").value = filters.data; $("fCat").value = filters.categoria;
  document.querySelectorAll(".cat").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.slug === filters.categoria)));
  $("btnClear").hidden = !Object.values(filters).some(Boolean);
}
function apply(scroll) { syncUi(); writeUrl(); loadEvents({ ...filters }); if (scroll) $("eventos").scrollIntoView({ behavior: "smooth" }); }

/* ---------- Categorias + select ---------- */
function buildCategories() {
  CATEGORIES.forEach((c) => {
    $("fCat").append(h("option", { value: c.slug }, c.label));
    const b = h("button", { class: "cat", type: "button", "data-slug": c.slug, "aria-pressed": "false",
      onclick: () => { filters.categoria = filters.categoria === c.slug ? "" : c.slug; apply(false); } }, withIcon(c.icon), c.label);
    $("cats").append(b);
  });
}

/* ---------- Busca ---------- */
function bindSearch() {
  $("searchForm").addEventListener("submit", (e) => {
    e.preventDefault(); // Enter também dispara submit
    filters.q = $("fQ").value.trim().replace(/\s+/g, " ");
    filters.data = $("fDate").value;
    filters.categoria = $("fCat").value;
    const p = new URLSearchParams();
    Object.entries(filters).forEach(([k, v]) => v && p.set(k, v));
    location.hash = "#/eventos" + (p.toString() ? "?" + p : ""); // listagem completa com filtros na URL
  });
  $("btnClear").addEventListener("click", () => { filters.q = filters.data = filters.categoria = ""; apply(false); });
  $("btnSearch").addEventListener("click", () => { $("fQ").scrollIntoView({ behavior: "smooth", block: "center" }); $("fQ").focus(); });
}

/* ---------- Navbar, popovers, rotas ---------- */
function bindNav() {
  const burger = $("burger");
  burger.addEventListener("click", () => { const o = $("menu").classList.toggle("open"); burger.setAttribute("aria-expanded", String(o)); });
  const pops = [["btnNotif", "popNotif"], ["btnUser", "popUser"]];
  pops.forEach(([b, p]) => $(b).addEventListener("click", (e) => {
    e.stopPropagation();
    pops.forEach(([bb, pp]) => { const open = pp === p && $(pp).hidden; $(pp).hidden = !open; $(bb).setAttribute("aria-expanded", String(open)); });
  }));
  document.addEventListener("click", () => pops.forEach(([b, p]) => { $(p).hidden = true; $(b).setAttribute("aria-expanded", "false"); }));
  document.addEventListener("keydown", (e) => e.key === "Escape" && pops.forEach(([, p]) => ($(p).hidden = true)));

  // Rotas centralizadas: se a página de destino ainda não existe, avisa em vez de quebrar.
  document.querySelectorAll("[data-route]").forEach((a) => {
    const dest = ROUTES[a.dataset.route];
    if (dest) a.setAttribute("href", dest);
    else a.addEventListener("click", (e) => { e.preventDefault(); toast("Esta página ainda está em desenvolvimento."); });
  });
  const social = Object.entries(SOCIAL);
  social.forEach(([k, url]) => { const a = document.querySelector(`[data-social="${k}"]`); if (url) { a.href = url; a.target = "_blank"; a.rel = "noopener noreferrer"; } else a.hidden = true; });
}

/* ---------- Estado de autenticação na UI ---------- */
function paintUser(user) {
  const nome = user?.displayName?.split(" ")[0] || user?.email?.split("@")[0];
  $("userName").textContent = user ? `Olá, ${nome}` : "Olá, visitante";
  $("avatar").textContent = (nome || "V")[0].toUpperCase();
  $("popUser").replaceChildren(...(user
    ? [h("a", { href: ROUTES.ingressos }, "Meus ingressos"), h("a", { href: ROUTES.favoritos }, "Favoritos"), h("button", { type: "button", onclick: () => window.vhAuth.signOut() }, "Sair")]
    : [h("a", { href: ROUTES.login }, "Entrar ou cadastrar")]));
}

/* ---------- Roteador por hash: #/nome/arg?query ---------- */
const TITLES = { eventos: "Eventos", evento: "Evento", ingressos: "Meus ingressos", casa: "Sobre a Casa", contato: "Contato", avaliacoes: "Avaliações", favoritos: "Favoritos" };
function route(scroll = true) {
  const m = location.hash.match(/^#\/([\w-]*)\/?([^?]*)(?:\?(.*))?$/);
  const name = m?.[1] || ""; // qualquer outro hash (#eventos antigo) = Home
  $("v-home").hidden = !!name; $("view").hidden = !name;
  const key = name === "evento" ? "eventos" : name;
  document.querySelectorAll(".menu a").forEach((a) => {
    const on = (a.dataset.route ? ROUTES[a.dataset.route] : "#/") === "#/" + key;
    a.classList.toggle("is-active", on); on ? a.setAttribute("aria-current", "page") : a.removeAttribute("aria-current");
  });
  $("menu").classList.remove("open"); $("burger").setAttribute("aria-expanded", "false");
  document.title = `Verve Hall — ${TITLES[name] || "Início"}`;
  if (!name) return;
  if (scroll) scrollTo(0, 0);
  render(name, m[2], new URLSearchParams(m[3] || ""), $("view"));
}
addEventListener("hashchange", () => route());

/* ---------- Init ---------- */
paintIcons();
readUrl(); buildCategories(); bindSearch(); bindNav(); syncUi();
loadEvents({ ...filters });
loadReviews();
// vh:auth dispara no 1º estado e em login/logout; "ready" cobre o caso de ele ter disparado antes deste módulo carregar.
let authPainted = false;
const onAuth = (u) => { paintUser(u); loadTickets(); loadEvents({ ...filters }); route(false); }; // favoritos dependem do login
window.vhAuth.ready.then((u) => { if (!authPainted) { authPainted = true; onAuth(u); } });
document.addEventListener("vh:auth", (e) => { authPainted = true; onAuth(e.detail); });
route();
showWelcome();
