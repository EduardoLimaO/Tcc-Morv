/* Autenticação da Home (Firebase). Baseado no home.js original, mas SEM redirecionar visitantes:
   a Home é pública; só ingressos e favoritos exigem login. Expõe window.vhAuth para os módulos. */
const firebaseConfig = {
  apiKey: "AIzaSyCYh9p_e8bi99ndL_o33UHYil493m2vMAs",
  authDomain: "vervehall.firebaseapp.com",
  projectId: "vervehall",
  appId: "1:800783967066:web:a8b7700b4386c03e874963"
};
firebase.initializeApp(firebaseConfig);
const auth = firebase.auth();

window.vhAuth = {
  user: null,
  ready: new Promise((resolve) => {
    auth.onAuthStateChanged((user) => {
      window.vhAuth.user = user;
      resolve(user);
      document.dispatchEvent(new CustomEvent("vh:auth", { detail: user }));
    });
  }),
  getToken: () => (auth.currentUser ? auth.currentUser.getIdToken() : Promise.resolve(null)),
  signOut: () => auth.signOut()
};
