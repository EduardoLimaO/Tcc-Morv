/* Configuração central da Home. Tudo que muda entre ambientes fica aqui.
   Em produção (Firebase Hosting) o PHP NÃO roda: defina window.VH_API_BASE antes de carregar main.js
   apontando para o servidor PHP, ex.: <script>window.VH_API_BASE="https://api.seudominio.com/api/"</script> */
export const API_BASE = window.VH_API_BASE || "/api/";

// Endpoints PROPOSTOS (ainda não existem no backend atual: só api/perfil.php existe).
export const ENDPOINTS = {
  eventos: "eventos.php",
  avaliacoes: "avaliacoes.php",
  ingressos: "meus_ingressos.php",
  favoritos: "favoritos.php",
  reservas: "reservas.php",
  contato: "contato.php"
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
