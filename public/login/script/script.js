
/* =====================================================
   1) CONFIGURAÇÃO DO FIREBASE
   ===================================================== */

const firebaseConfig = {
  apiKey: "AIzaSyCYh9p_e8bi99ndL_o33UHYil493m2vMAs",
  authDomain: "vervehall.firebaseapp.com",
  projectId: "vervehall",
  appId: "1:800783967066:web:a8b7700b4386c03e874963",
};

const REDIRECT_URL = "/homepage/home.html";

const configured = !firebaseConfig.apiKey.startsWith("COLE_AQUI");

let auth = null;

if (configured && window.firebase) {
  firebase.initializeApp(firebaseConfig);
  auth = firebase.auth();
  auth.languageCode = "pt-BR";
}

const demo = !auth;


/* =====================================================
   2) UTILITÁRIOS
   ===================================================== */

const DURATION = 600;
let animating = false;
let resetCode = null;

const $ = (id) => document.getElementById(id);

const wait = (ms) => new Promise((r) => setTimeout(r, ms));


/* TOAST */

const toastEl = document.createElement("div");

toastEl.className = "toast";

document.body.appendChild(toastEl);

let toastTimer;

function toast(message, type = "info") {
  toastEl.textContent = message;

  toastEl.className =
    "toast is-visible " +
    (type === "error"
      ? "is-error"
      : type === "success"
      ? "is-success"
      : "");

  clearTimeout(toastTimer);

  toastTimer = setTimeout(() => {
    toastEl.classList.remove("is-visible");
  }, 4500);
}


/* MENSAGENS DE ERRO DO FIREBASE */

const ERRORS = {
  "auth/invalid-email": "Email inválido.",
  "auth/user-not-found": "Email ou senha incorretos.",
  "auth/wrong-password": "Email ou senha incorretos.",
  "auth/invalid-credential": "Email ou senha incorretos.",
  "auth/email-already-in-use": "Este email já está cadastrado.",
  "auth/weak-password": "A senha precisa ter pelo menos 6 caracteres.",
  "auth/too-many-requests": "Muitas tentativas. Tente novamente mais tarde.",
  "auth/network-request-failed": "Sem conexão. Verifique sua internet.",
  "auth/account-exists-with-different-credential":
    "Já existe uma conta com esse email usando outro método de login.",
  "auth/popup-blocked":
    "O navegador bloqueou a janela de login. Libere pop-ups.",
  "auth/unauthorized-domain":
    "Domínio não autorizado no Firebase (Authentication > Settings > Authorized domains).",
  "auth/operation-not-allowed":
    "Esse método de login não está ativado no Firebase.",
  "auth/expired-action-code": "Este link expirou. Peça um novo.",
  "auth/invalid-action-code": "Este link é inválido ou já foi usado.",
};

function showError(err) {
  if (
    err.code === "auth/popup-closed-by-user" ||
    err.code === "auth/cancelled-popup-request"
  ) {
    return;
  }

  console.error(err);

  toast(
    ERRORS[err.code] || "Algo deu errado. Tente novamente.",
    "error"
  );
}

function demoNotice() {
  toast(
    "Modo demonstração: configure o Firebase no topo do script.js para ativar.",
    "error"
  );
}

function setLoading(button, loading) {
  if (!button) return;

  if (loading) {
    button.dataset.label = button.textContent;
    button.textContent = "Aguarde...";
  } else if (button.dataset.label) {
    button.textContent = button.dataset.label;
  }

  button.disabled = loading;
}


/* LOGIN BEM-SUCEDIDO */

function onLoginSuccess(user) {
  const name = user.displayName
    ? user.displayName.split(" ")[0]
    : "";

  toast(
    "Bem-vindo" + (name ? ", " + name : "") + "!",
    "success"
  );

  window.location.replace(REDIRECT_URL);
}


/* =====================================================
   3) ANIMAÇÃO ENTRE TELAS
   ===================================================== */

function switchCard(targetId) {
  if (animating) return;

  const current = document.querySelector(".card.is-active");
  const next = $(targetId);

  if (!current || !next || current === next) return;

  animating = true;

  current.classList.remove("is-active");
  current.classList.add("is-left");

  next.classList.remove("is-right", "is-left");
  next.classList.add("is-active");

  setTimeout(() => {
    current.classList.add("no-transition");
    current.classList.remove("is-left");
    current.classList.add("is-right");

    void current.offsetWidth;

    current.classList.remove("no-transition");

    animating = false;
  }, DURATION);
}

function showCardInstant(targetId) {
  document.querySelectorAll(".card").forEach((card) => {
    card.classList.add("no-transition");

    card.classList.remove(
      "is-active",
      "is-left",
      "is-right"
    );

    card.classList.add(
      card.id === targetId ? "is-active" : "is-right"
    );

    void card.offsetWidth;

    card.classList.remove("no-transition");
  });
}

document.querySelectorAll(".js-switch").forEach((link) => {
  link.addEventListener("click", (e) => {
    e.preventDefault();

    const target = link.dataset.target;

    if (target === "forgot-card" && !resetCode) {
      setStep(1);
    }

    switchCard(target);
  });
});


/* =====================================================
   4) LOGIN COM EMAIL E SENHA
   ===================================================== */

$("login-form").addEventListener("submit", async (e) => {
  e.preventDefault();

  const [email, senha] = e.target.querySelectorAll("input");

  const btn = e.target.querySelector(
    "button[type=submit]"
  );

  if (!email.value || !senha.value) {
    return toast("Preencha email e senha.", "error");
  }

  if (demo) return demoNotice();

  setLoading(btn, true);

  try {
    const { user } = await auth.signInWithEmailAndPassword(
      email.value.trim(),
      senha.value
    );

    onLoginSuccess(user);

  } catch (err) {
    showError(err);

  } finally {
    setLoading(btn, false);
  }
});


/* =====================================================
   5) REGISTRO E VALIDAÇÃO DO CPF
   ===================================================== */

const cpf = $("cpf");


/* MÁSCARA DO CPF */

function aplicarMascaraCPF(valor) {
  let v = valor.replace(/\D/g, "").slice(0, 11);

  v = v.replace(/(\d{3})(\d)/, "$1.$2");
  v = v.replace(/(\d{3})(\d)/, "$1.$2");
  v = v.replace(/(\d{3})(\d{1,2})$/, "$1-$2");

  return v;
}


/* VALIDAÇÃO REAL DO CPF */

function validarCPF(valor) {
  const cpfNumeros = valor.replace(/\D/g, "");

  // Precisa ter exatamente 11 números
  if (cpfNumeros.length !== 11) {
    return false;
  }

  // Rejeita CPFs com todos os números iguais
  if (/^(\d)\1{10}$/.test(cpfNumeros)) {
    return false;
  }

  // Calcula o primeiro dígito verificador
  let soma = 0;

  for (let i = 0; i < 9; i++) {
    soma += Number(cpfNumeros[i]) * (10 - i);
  }

  let resto = (soma * 10) % 11;

  if (resto === 10) {
    resto = 0;
  }

  if (resto !== Number(cpfNumeros[9])) {
    return false;
  }

  // Calcula o segundo dígito verificador
  soma = 0;

  for (let i = 0; i < 10; i++) {
    soma += Number(cpfNumeros[i]) * (11 - i);
  }

  resto = (soma * 10) % 11;

  if (resto === 10) {
    resto = 0;
  }

  if (resto !== Number(cpfNumeros[10])) {
    return false;
  }

  return true;
}


/* APLICA A MÁSCARA ENQUANTO DIGITA */

cpf.addEventListener("input", () => {
  cpf.value = aplicarMascaraCPF(cpf.value);
});


/* =====================================================
   6) PERFIL NO MYSQL (API PHP)
   ===================================================== */

async function salvarPerfilNoMySQL(user, nome, cpfValor) {
  const idToken = await user.getIdToken();

  const resposta = await fetch(`${window.VH_API_BASE}perfil.php`, {
    method: "POST",

    headers: {
      "Content-Type": "application/json",
      "Authorization": "Bearer " + idToken
    },

    body: JSON.stringify({
      nome: nome.trim(),
      email: (user.email || "").trim(),
      cpf: cpfValor.replace(/\D/g, "")
    })
  });

  const resultado = await resposta.json().catch(() => ({}));

  if (!resposta.ok) {
    throw new Error(
      resultado.erro ||
      "Não foi possível salvar o perfil no banco."
    );
  }

  return resultado;
}


/* =====================================================
   7) ENVIO DO FORMULÁRIO DE CADASTRO
   ===================================================== */

$("register-form").addEventListener("submit", async (e) => {
  e.preventDefault();

  const [nome, email, cpfInput, senha, confirma] =
    e.target.querySelectorAll("input");

  const btn = e.target.querySelector(
    "button[type=submit]"
  );

  if (
    !nome.value.trim() ||
    !email.value.trim() ||
    !cpfInput.value.trim() ||
    !senha.value ||
    !confirma.value
  ) {
    return toast("Preencha todos os campos.", "error");
  }

  // Verifica o CPF antes de criar a conta
  if (!validarCPF(cpfInput.value)) {
    return toast("CPF inválido. Confira os números digitados.", "error");
  }

  // Verifica se as senhas são iguais
  if (senha.value !== confirma.value) {
    return toast("As senhas não conferem.", "error");
  }

  // Verifica tamanho mínimo da senha
  if (senha.value.length < 6) {
    return toast(
      "A senha precisa ter pelo menos 6 caracteres.",
      "error"
    );
  }

  if (demo) return demoNotice();

  setLoading(btn, true);

  try {
    const { user } = await auth.createUserWithEmailAndPassword(
      email.value.trim(),
      senha.value
    );

    await user.updateProfile({
      displayName: nome.value.trim()
    });

    try {
      await salvarPerfilNoMySQL(
        user,
        nome.value,
        cpfInput.value
      );

    } catch (apiErr) {
      console.error(apiErr);

      toast(
        "Conta criada no Firebase, mas o perfil não foi salvo no MySQL. Confira a API.",
        "error"
      );
    }

    onLoginSuccess(user);

  } catch (err) {
    showError(err);

  } finally {
    setLoading(btn, false);
  }
});


/* =====================================================
   8) LOGIN SOCIAL (GOOGLE, APPLE E FACEBOOK)
   ===================================================== */

function getProvider(name) {
  if (name === "google") {
    return new firebase.auth.GoogleAuthProvider();
  }

  if (name === "facebook") {
    return new firebase.auth.FacebookAuthProvider();
  }

  if (name === "apple") {
    const provider = new firebase.auth.OAuthProvider("apple.com");

    provider.addScope("email");
    provider.addScope("name");

    return provider;
  }
}

document.querySelectorAll(".social-btn").forEach((btn) => {
  btn.addEventListener("click", async () => {
    if (demo) return demoNotice();

    if (window.location.protocol === "file:") {
      return toast(
        "O login social não funciona abrindo o arquivo direto. Use um servidor local (ex: Live Server).",
        "error"
      );
    }

    const all = document.querySelectorAll(".social-btn");

    all.forEach((b) => {
      b.disabled = true;
    });

    try {
      const { user } = await auth.signInWithPopup(
        getProvider(btn.dataset.provider)
      );

      onLoginSuccess(user);

    } catch (err) {
      showError(err);

    } finally {
      all.forEach((b) => {
        b.disabled = false;
      });
    }
  });
});


/* =====================================================
   9) RECUPERAÇÃO DE SENHA
   ===================================================== */

const stepItems = document.querySelectorAll(
  "#stepper .stepper-item"
);

const stepPanels = document.querySelectorAll(
  "#forgot-card .step-panel"
);

const demoLinkBtn = $("demo-link-btn");

function setStep(n) {
  stepItems.forEach((item, i) => {
    item.classList.toggle("active", i < n);
    item.classList.toggle("current", i === n - 1);
  });

  stepPanels.forEach((panel) => {
    panel.classList.toggle(
      "is-visible",
      Number(panel.dataset.step) === n
    );
  });
}

let lastEmail = "";
let resendTimer;


async function sendResetEmail(email) {
  if (demo) return wait(700);

  await auth.sendPasswordResetEmail(email);
}


function startResendCooldown(seconds = 30) {
  const btn = $("resend-btn");

  let left = seconds;

  btn.disabled = true;

  btn.textContent = "Reenviar email (" + left + "s)";

  clearInterval(resendTimer);

  resendTimer = setInterval(() => {
    left -= 1;

    if (left <= 0) {
      clearInterval(resendTimer);

      btn.disabled = false;
      btn.textContent = "Reenviar email";

    } else {
      btn.textContent = "Reenviar email (" + left + "s)";
    }
  }, 1000);
}


/* PASSO 1 -> PASSO 2 */

$("forgot-form").addEventListener("submit", async (e) => {
  e.preventDefault();

  const email = $("forgot-email").value.trim();

  const btn = e.target.querySelector(
    "button[type=submit]"
  );

  if (!email) {
    return toast("Informe seu email.", "error");
  }

  setLoading(btn, true);

  try {
    await sendResetEmail(email);

    lastEmail = email;

    $("sent-email").textContent = email;

    demoLinkBtn.hidden = !demo;

    setStep(2);

    startResendCooldown();

  } catch (err) {
    showError(err);

  } finally {
    setLoading(btn, false);
  }
});


/* REENVIAR EMAIL */

$("resend-btn").addEventListener("click", async (e) => {
  if (!lastEmail) return;

  e.currentTarget.disabled = true;

  try {
    await sendResetEmail(lastEmail);

    toast("Email reenviado!", "success");

  } catch (err) {
    showError(err);
  }

  startResendCooldown();
});


/* MODO DEMONSTRAÇÃO */

demoLinkBtn.addEventListener("click", () => {
  $("reset-email-label").textContent = lastEmail;

  setStep(3);
});


/* PASSO 3 -> PASSO 4 */

$("reset-form").addEventListener("submit", async (e) => {
  e.preventDefault();

  const [nova, confirma] = e.target.querySelectorAll("input");

  const btn = e.target.querySelector(
    "button[type=submit]"
  );

  if (nova.value.length < 6) {
    return toast(
      "A senha precisa ter pelo menos 6 caracteres.",
      "error"
    );
  }

  if (nova.value !== confirma.value) {
    return toast("As senhas não conferem.", "error");
  }

  setLoading(btn, true);

  try {
    if (demo) {
      await wait(700);

    } else {
      if (!resetCode) return;

      await auth.confirmPasswordReset(
        resetCode,
        nova.value
      );

      resetCode = null;

      window.history.replaceState(
        {},
        "",
        window.location.pathname
      );
    }

    e.target.reset();

    setStep(4);

  } catch (err) {
    showError(err);

  } finally {
    setLoading(btn, false);
  }
});


/* SE A PÁGINA FOI ABERTA PELO LINK DO EMAIL */

(async function handleResetLink() {
  const params = new URLSearchParams(
    window.location.search
  );

  if (
    !auth ||
    params.get("mode") !== "resetPassword" ||
    !params.get("oobCode")
  ) {
    return;
  }

  try {
    const code = params.get("oobCode");

    const email = await auth.verifyPasswordResetCode(code);

    resetCode = code;

    $("reset-email-label").textContent = email;

    showCardInstant("forgot-card");

    setStep(3);

  } catch (err) {
    showError(err);
  }
})();
// =====================================================
// 10) VERIFICAR SE O USUÁRIO JÁ ESTÁ CONECTADO
// =====================================================

const goHomeBtn = $("go-home-btn");
const stage = document.querySelector(".stage");

// Botão para voltar à página principal
goHomeBtn.addEventListener("click", () => {
  window.location.replace(REDIRECT_URL);
});

// Evita mostrar o formulário antes de verificar a sessão
if (auth && stage) {
  stage.style.visibility = "hidden";
}

// Verifica a autenticação do Firebase
if (auth) {

  auth.onAuthStateChanged((user) => {

    if (user) {
      // Usuário já está conectado
      showCardInstant("already-logged-card");

    } else {
      // Usuário não está conectado
      showCardInstant("login-card");
    }

    if (stage) {
      stage.style.visibility = "visible";
    }

  });

  // Verifica quando o usuário retorna pelo histórico do navegador
  window.addEventListener("pageshow", () => {

    if (auth.currentUser) {
      showCardInstant("already-logged-card");
    }

  });

}

// Mostrar e esconder senha ao clicar no olhinho
document.querySelectorAll(".toggle-password").forEach((olho) => {
    olho.addEventListener("click", () => {
        const campo = olho.parentElement.querySelector("input");

        if (!campo) return;

        if (campo.type === "password") {
            campo.type = "text";
            olho.classList.remove("fa-eye");
            olho.classList.add("fa-eye-slash");
        } else {
            campo.type = "password";
            olho.classList.remove("fa-eye-slash");
            olho.classList.add("fa-eye");
        }
    });
});