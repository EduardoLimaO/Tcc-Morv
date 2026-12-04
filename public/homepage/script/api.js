import { API_BASE, ENDPOINTS } from "./config.js";

/* Erros tipados para a UI distinguir: network | http | invalid (resposta não-JSON/formato errado) */
export class ApiError extends Error {
  constructor(kind, message, status) { super(message); this.kind = kind; this.status = status; }
}

async function request(endpoint, { params, method = "GET", body, token } = {}) {
  const url = new URL(API_BASE + endpoint, window.location.href);
  Object.entries(params || {}).forEach(([k, v]) => v !== "" && v != null && url.searchParams.set(k, v));
  const headers = { Accept: "application/json" };
  if (body) headers["Content-Type"] = "application/json";
  if (token) headers.Authorization = `Bearer ${token}`;

  let res;
  try {
    res = await fetch(url, { method, headers, body: body ? JSON.stringify(body) : undefined });
  } catch {
    throw new ApiError("network", "Sem conexão com o servidor.");
  }
  const isJson = (res.headers.get("content-type") || "").includes("json");
  // Live Server / Firebase Hosting devolvem HTML (404 ou rewrite p/ index.html) para rotas inexistentes:
  if (!isJson) throw new ApiError("invalid", "O servidor não devolveu JSON (endpoint inexistente ou fora do ar).", res.status);
  let data;
  try { data = await res.json(); } catch { throw new ApiError("invalid", "JSON malformado.", res.status); }
  if (!res.ok) throw new ApiError("http", data?.erro || `Erro ${res.status}`, res.status);
  return data;
}

const list = (data, key) => {
  const arr = Array.isArray(data) ? data : data?.[key];
  if (!Array.isArray(arr)) throw new ApiError("invalid", `Formato inesperado (esperado array ou { ${key}: [] }).`);
  return arr;
};

const E = ENDPOINTS, auth = (t) => ({ token: t });
export const api = {
  eventos: async (f, t) => list(await request(E.eventos, { params: { limite: 6, ...f }, ...(t ? auth(t) : {}) }), "eventos"),
  categorias: async () => list(await request(E.categorias), "categorias"),
  async evento(id) {
    const d = await request(E.eventos, { params: { id } }), e = d?.evento || d;
    if (!e || e.id == null) throw new ApiError("invalid", "Evento não encontrado.");
    return e;
  },
  avaliacoes: async (limite = 3) => list(await request(E.avaliacoes, { params: { limite } }), "avaliacoes"),
  ingressos: async (t, limite = 1, incluirQr = true) => list(await request(E.ingressos, { params: { limite, qrs: incluirQr ? 1 : 0 }, ...auth(t) }), "ingressos"),
  favoritos: async (t) => list(await request(E.favoritos, { params: { limite: 24 }, ...auth(t) }), "favoritos"),
  setFavorito: (t, evento_id, favorito) => request(E.favoritos, { method: "POST", body: { evento_id, favorito }, ...auth(t) }),
  reservar: (t, evento_id, quantidade, lote_id) => request(E.reservas, { method: "POST", body: { evento_id, quantidade, lote_id }, ...auth(t) }),
  confirmarPagamentoSimulado: (t, pedido_id) => request(E.pagamentos, { method: "POST", body: { pedido_id, confirmar: true }, ...auth(t) }),
  cancelarPedido: (t, pedido_id) => request(E.pedidos, { method: "POST", body: { pedido_id, acao: "cancelar" }, ...auth(t) }),
  pedidos: async (t) => list(await request(E.pedidos, auth(t)), "pedidos"),
  perfil: (t) => request(E.perfil, auth(t)),
  atualizarPerfil: (t, body) => request(E.perfil, { method: "PUT", body, ...auth(t) }),
  ingresso: (t, id) => request(E.ingresso, { params: { id }, ...auth(t) }),
  notificacoes: async (t, limite = 50) => list(await request(E.notificacoes, { params: { limite }, ...auth(t) }), "notificacoes"),
  marcarNotificacaoLida: (t, id) => request(E.notificacoes, { method: "POST", body: { id }, ...auth(t) }),
  enviarAvaliacao: (t, body) => request(E.avaliacoes, { method: "POST", body, ...auth(t) }),
  contato: (body, t) => request(E.contato, { method: "POST", body, ...(t ? auth(t) : {}) }),
  propostaB2b: (body) => request(E.propostaB2b, { method: "POST", body })
};
