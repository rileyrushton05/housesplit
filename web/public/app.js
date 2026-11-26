// span with a class for colouring part of a line (textContent so it's never run as html)
function styled(text, className) {
    const span = document.createElement('span');
    span.className = className;
    span.textContent = text;
    return span;
}

function nameTag(nickname) {
    return styled(nickname, 'name');
}

const authView     = document.getElementById('auth-view');
const homeView     = document.getElementById('home-view');
const loginForm    = document.getElementById('login-form');
const registerForm = document.getElementById('register-form');
const messageBox   = document.getElementById('message');

let currentUser = null;
let messageTimer = null;

// error pop-up that hides itself after 5 seconds
function showMessage(text) {
    messageBox.textContent = text;
    clearTimeout(messageTimer);

    if (text !== '') {
        messageTimer = setTimeout(() => {
            messageBox.textContent = '';
        }, 5000);
    }
}

function showLoggedIn(user) {
    currentUser = user;
    document.getElementById('user-nickname').textContent = user.nickname;
    authView.hidden = true;
    homeView.hidden = false;
    showMessage('');
    loadHouse();
}

function showLoggedOut() {
    currentUser = null;
    stopFeed();
    selectTab(false);  // always come back to "Log in", even if you signed up in this tab
    authView.hidden = false;
    homeView.hidden = true;
    showInviteNotice();
}

function selectTab(showRegister) {
    loginForm.hidden = showRegister;
    registerForm.hidden = !showRegister;
    document.getElementById('show-login').classList.toggle('active', !showRegister);
    document.getElementById('show-register').classList.toggle('active', showRegister);
    showMessage('');
}

function formValues(form) {
    return Object.fromEntries(new FormData(form));
}

async function submitAuthForm(event, apiCall) {
    event.preventDefault();
    const result = await apiCall(formValues(event.target));

    if (!result.ok) {
        showMessage(result.data.error || 'Something went wrong');
        return;
    }

    event.target.reset();
    showLoggedIn(result.data.user);
}

async function handleLogout() {
    await api.logout();
    showLoggedOut();
}

// shows which pod answered and its version, for the scaling and rollout demos
async function showBuildInfo() {
    const result = await api.health();

    if (result.ok) {
        const { service, version, host } = result.data;
        document.getElementById('build-info').textContent = `${service} v${version} on ${host}`;
    }
}

async function start() {
    rememberJoinLink();
    showBuildInfo();

    const result = await api.me();
    if (result.ok) {
        showLoggedIn(result.data.user);
    } else {
        showLoggedOut();
    }
}

document.getElementById('show-login').addEventListener('click', () => selectTab(false));
document.getElementById('show-register').addEventListener('click', () => selectTab(true));
document.getElementById('logout-button').addEventListener('click', handleLogout);
loginForm.addEventListener('submit', (event) => submitAuthForm(event, api.login));
registerForm.addEventListener('submit', (event) => submitAuthForm(event, api.register));

start();
