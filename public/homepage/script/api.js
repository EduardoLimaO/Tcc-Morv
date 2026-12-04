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
  eventos: async (f) => list(await request(E.eventos, { params: { limite: 6, ...f } }), "eventos"),
  async evento(id) {
    const d = await request(E.eventos, { params: { id } }), e = d?.evento || d;
    if (!e || e.id == null) throw new ApiError("invalid", "Evento não encontrado.");
    return e;
  },
  avaliacoes: async (limite = 3) => list(await request(E.avaliacoes, { params: { limite } }), "avaliacoes"),
  ingressos: async (t, limite = 1) => list(await request(E.ingressos, { params: { limite }, ...auth(t) }), "ingressos"),
  favoritos: async (t) => list(await request(E.favoritos, { params: { limite: 24 }, ...auth(t) }), "favoritos"),
  setFavorito: (t, evento_id, favorito) => request(E.favoritos, { method: "POST", body: { evento_id, favorito }, ...auth(t) }),
  reservar: (t, evento_id, quantidade) => request(E.reservas, { method: "POST", body: { evento_id, quantidade }, ...auth(t) }),
  enviarAvaliacao: (t, body) => request(E.avaliacoes, { method: "POST", body, ...auth(t) }),
  contato: (body) => request(E.contato, { method: "POST", body })
};
