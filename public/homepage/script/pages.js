/* Páginas internas (renderizadas em #view pelo roteador de main.js). */
import { api } from "./api.js";
import { ROUTES, CATEGORIES, CONTACT } from "./config.js";
import { h, withIcon, safeUrl, parseDate, longWhen, brl, toast, stateBox, skeletons } from "./utils.js";
import { card, buyable, fallbackImage } from "./events.js";
import { ticketCard } from "./tickets.js";
import { card as reviewCard } from "./reviews.js";

const user = () => window.vhAuth?.user;
const token = () => window.vhAuth.getToken();
const head = (t, sub) => h("header", { class: "pg__h" }, h("h1", {}, t), sub ? h("p", { class: "muted" }, sub) : null);
const loginBox = (msg) => stateBox(msg, "Entrar", () => (location.href = ROUTES.login));
const field = (label, input) => h("label", { class: "ff" }, h("span", {}, label), input);
const cards = (list, empty) => h("div", { class: "grid3" }, ...(list.length ? list.map(card) : [stateBox(empty)]));
const goEvents = () => (location.hash = "#/eventos");

const pages = {
  async eventos(el, _, p) {
    const f = { q: p.get("q") || "", data: p.get("data") || "", categoria: p.get("categoria") || "" };
    const qi = h("input", { type: "search", placeholder: "Artista ou evento", "aria-label": "Buscar", value: f.q, maxlength: 80 });
    const di = h("input", { type: "date", "aria-label": "Data", value: f.data });
    const ci = h("select", { "aria-label": "Categoria" }, h("option", { value: "" }, "Todas as categorias"),
      ...CATEGORIES.map((c) => h("option", { value: c.slug, selected: c.slug === f.categoria }, c.label)));
    const go = (e) => {
      e.preventDefault();
      const q = new URLSearchParams();
      [["q", qi.value.trim()], ["data", di.value], ["categoria", ci.value]].forEach(([k, v]) => v && q.set(k, v));
      location.hash = "#/eventos" + (q.toString() ? "?" + q : "");
    };
    const form = h("form", { class: "flt", role: "search", onsubmit: go }, qi, di, ci,
      h("button", { class: "btn btn--p", type: "submit" }, "Buscar"),
      Object.values(f).some(Boolean) ? h("a", { class: "link", href: "#/eventos" }, "Limpar") : null);
    el.replaceChildren(head("Eventos"), form, h("div", { class: "grid3" }, ...skeletons(3)));
    const list = buyable(await api.eventos({ ...f, limite: 24 }));
    el.lastChild.replaceWith(cards(list, Object.values(f).some(Boolean) ? "Nenhum evento encontrado para esses filtros." : "Nenhum evento disponível no momento."));
  },

  async evento(el, id) {
    const e = await api.evento(id);
    const d = parseDate(e.inicio), img = safeUrl(e.imagem_url) || fallbackImage(e.id);
    const open = !["cancelado", "esgotado", "encerrado"].includes(String(e.status || "").toLowerCase());
    const qty = h("select", { "aria-label": "Quantidade" }, ...[1, 2, 3, 4, 5, 6].map((n) => h("option", { value: n }, `${n} ingresso${n > 1 ? "s" : ""}`)));
    const buy = h("button", { class: "btn btn--p", type: "button", disabled: !open }, open ? "Comprar ingresso" : "Indisponível");
    buy.addEventListener("click", async () => {
      if (!user()) { toast("Entre na sua conta para comprar."); setTimeout(() => (location.href = ROUTES.login), 900); return; }
      buy.disabled = true;
      try { await api.reservar(await token(), e.id, +qty.value); toast("Reserva registrada!"); location.hash = "#/ingressos"; }
      catch { toast("Não foi possível concluir agora. Tente novamente."); buy.disabled = false; }
    });
    el.replaceChildren(h("a", { class: "link", href: "#/eventos" }, "← Voltar aos eventos"),
      h("article", { class: "detail" },
        h("div", { class: "detail__img" }, img ? h("img", { src: img, alt: `Imagem de ${e.titulo}` }) : null),
        h("div", { class: "detail__b" },
          e.categoria ? h("span", { class: "tag" }, CATEGORIES.find((c) => c.slug === e.categoria)?.label || e.categoria) : null,
          h("h1", {}, e.titulo),
          d ? h("p", { class: "meta" }, withIcon("cal"), " ", longWhen(d)) : null,
          e.local ? h("p", { class: "meta" }, withIcon("pin"), " ", [e.local, e.cidade].filter(Boolean).join(" • ")) : null,
          e.descricao ? h("p", {}, e.descricao) : null,
          e.preco_inicial != null ? h("p", { class: "meta" }, "a partir de ", h("b", { class: "price" }, brl(e.preco_inicial))) : null,
          h("div", { class: "buy" }, qty, buy))));
  },

  async ingressos(el) {
    if (!user()) return el.replaceChildren(head("Meus ingressos"), loginBox("Entre na sua conta para consultar seus ingressos."));
    const list = await api.ingressos(await token(), 50);
    el.replaceChildren(head("Meus ingressos"), h("div", { class: "stack" }, ...(list.length ? list.map(ticketCard)
      : [stateBox("Você ainda não tem ingressos.", "Explorar eventos", goEvents)])));
  },

  async favoritos(el) {
    if (!user()) return el.replaceChildren(head("Favoritos"), loginBox("Entre na sua conta para ver seus favoritos."));
    const list = (await api.favoritos(await token())).map((e) => ({ ...e, favorito: true }));
    el.replaceChildren(head("Favoritos"), cards(list, "Você ainda não favoritou nenhum evento."));
  },

  async avaliacoes(el) {
    const list = (await api.avaliacoes(30)).filter((r) => r?.comentario);
    const nota = h("select", { "aria-label": "Nota" }, ...[5, 4, 3, 2, 1].map((n) => h("option", { value: n }, "★".repeat(n))));
    const txt = h("textarea", { rows: 3, maxlength: 500, required: true, placeholder: "Conte como foi sua experiência" });
    const form = user()
      ? h("form", { class: "form", onsubmit: async (e) => {
          e.preventDefault();
          if (txt.value.trim().length < 10) return toast("Escreva pelo menos 10 caracteres.");
          try { await api.enviarAvaliacao(await token(), { nota: +nota.value, comentario: txt.value.trim() }); toast("Obrigado pela avaliação!"); txt.value = ""; }
          catch { toast("Não foi possível enviar agora. Tente novamente."); }
        } }, h("h2", {}, "Deixe sua avaliação"), field("Nota", nota), field("Comentário", txt), h("button", { class: "btn btn--p", type: "submit" }, "Enviar"))
      : loginBox("Entre na sua conta para avaliar.");
    el.replaceChildren(head("Quem viveu, recomenda"),
      h("div", { class: "grid3" }, ...(list.length ? list.map(reviewCard) : [stateBox("Ainda não há avaliações.")])), form);
  },

  async casa(el) {
    const servicos = ["Planejamento de eventos", "Orçamentos e contratos", "Alvarás", "Coordenação de fornecedores", "Buffet", "Som e iluminação", "Segurança", "Decoração", "Execução do evento"];
    el.replaceChildren(head("Sobre a Casa", "Verve Hall — uma plataforma da VERVE, produtora de eventos."),
      h("p", { class: "lead" }, "A VERVE planeja e realiza cada evento do início ao fim, e o Verve Hall é o lugar para encontrar os próximos shows e garantir seu ingresso."),
      h("h2", { class: "pg__s" }, "O que a VERVE faz"),
      h("ul", { class: "chips" }, ...servicos.map((s) => h("li", {}, s))),
      h("p", {}, h("a", { class: "btn btn--p", href: "#/contato?assunto=evento" }, "Produza seu evento")));
  },

  async contato(el, _, p) {
    const u = user();
    const nome = h("input", { required: true, maxlength: 150, autocomplete: "name", value: u?.displayName || "" });
    const email = h("input", { type: "email", required: true, maxlength: 254, autocomplete: "email", value: u?.email || "" });
    const assunto = h("select", {}, ...[["duvida", "Dúvida"], ["evento", "Produzir meu evento"], ["outro", "Outro assunto"]]
      .map(([v, l]) => h("option", { value: v, selected: v === p.get("assunto") }, l)));
    const msg = h("textarea", { rows: 5, required: true, maxlength: 1500 });
    const trap = h("input", { class: "trap", tabindex: "-1", autocomplete: "off", "aria-hidden": "true", name: "site" }); // honeypot anti-spam
    const form = h("form", { class: "form", novalidate: true, onsubmit: async (e) => {
      e.preventDefault();
      if (trap.value) return;
      if (!nome.value.trim() || !/^\S+@\S+\.\S+$/.test(email.value) || msg.value.trim().length < 10) return toast("Preencha nome, e-mail válido e uma mensagem (mín. 10 caracteres).");
      try {
        await api.contato({ nome: nome.value.trim(), email: email.value.trim(), assunto: assunto.value, mensagem: msg.value.trim() });
        form.replaceWith(stateBox("Mensagem enviada! Retornaremos em breve.", "Voltar ao início", () => (location.hash = "#/")));
      } catch { toast(CONTACT.email ? `Não foi possível enviar. Escreva para ${CONTACT.email}.` : "Não foi possível enviar agora. Tente novamente."); }
    } }, field("Nome", nome), field("E-mail", email), field("Assunto", assunto), field("Mensagem", msg), trap,
      h("button", { class: "btn btn--p", type: "submit" }, "Enviar mensagem"));
    const canais = [["E-mail", CONTACT.email], ["Telefone", CONTACT.telefone], ["Endereço", CONTACT.endereco]].filter(([, v]) => v);
    el.replaceChildren(head("Contato", "Fale com a equipe do Verve Hall."), form,
      canais.length ? h("ul", { class: "chan" }, ...canais.map(([k, v]) => h("li", {}, h("b", {}, k + ": "), v))) : null);
  }
};

export async function render(name, arg, params, el) {
  if (!pages[name]) {
    el.replaceChildren(head("Página não encontrada"), stateBox("Não encontramos essa página.", "Voltar ao início", () => (location.hash = "#/")));
    return;
  }
  el.replaceChildren(h("div", { class: "skel", "aria-hidden": "true" }));
  try { await pages[name](el, arg, params); }
  catch (err) {
    console.error("[página]", name, err.kind, err.status, err.message);
    el.replaceChildren(stateBox(err.kind === "network" ? "Sem conexão com o servidor. Verifique sua internet." : "Não foi possível carregar esta página agora.",
      "Tentar novamente", () => render(name, arg, params, el)));
  }
}
