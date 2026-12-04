/* A URL absoluta da hospedagem PHP fica centralizada em /api-config.js. */
export const API_BASE = window.VH_API_BASE;
if (!/^https:\/\//i.test(API_BASE || "")) {
  throw new Error("VH_API_BASE deve conter a URL HTTPS absoluta da API PHP.");
}

export const ENDPOINTS = {
  eventos: "eventos.php",
  categorias: "categorias.php",
  avaliacoes: "avaliacoes.php",
  ingressos: "meus_ingressos.php",
  favoritos: "favoritos.php",
  reservas: "reservas.php",
  pagamentos: "pagamentos_simulados.php",
  pedidos: "pedidos.php",
  contato: "contato.php",
  perfil: "perfil.php",
  notificacoes: "notificacoes.php",
  propostaB2b: "proposta_b2b.php",
  ingresso: "ingresso.php"
};

// Destinos de navegação. Páginas ainda não criadas ficam como "#" e avisam o usuário.
export const ROUTES = {
  eventos: "#/eventos",
  ingressos: "#/ingressos",
  casa: "#/casa",
  contato: "#/contato",
  avaliacoes: "#/avaliacoes",
  favoritos: "#/favoritos",
  login: "/",                   // index.html (login/cadastro)
  evento: (id) => `#/evento/${encodeURIComponent(id)}`
};

// Preencha com os canais oficiais; links vazios ficam ocultos no rodapé.
// Canais de contato exibidos na página Contato (vazio = oculto). Não invento dados da VERVE.
export const CONTACT = { email: "", telefone: "", endereco: "" };

export const SOCIAL = { instagram: "", tiktok: "", youtube: "" };

export const CATEGORIES = [
  { slug: "shows", label: "Shows", icon: "music" },
  { slug: "festivais", label: "Festivais", icon: "star" },
  { slug: "dj-sets", label: "DJ sets", icon: "disc" },
  { slug: "stand-up", label: "Stand-up", icon: "mic" },
  { slug: "internacional", label: "Internacional", icon: "globe" }
];
