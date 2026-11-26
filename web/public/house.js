// invite code is kept here until they've logged in
const PENDING_CODE_KEY = 'pendingJoinCode';

const noHouseView  = document.getElementById('no-house-view');
const houseView    = document.getElementById('house-view');
const joinForm     = document.getElementById('join-form');
const createForm   = document.getElementById('create-form');
const inviteNotice = document.getElementById('invite-notice');

// /join/ABCD1234 -> save the code and change the url back to /
function rememberJoinLink() {
    const match = location.pathname.match(/^\/join\/([A-Za-z0-9]{8})$/);

    if (match) {
        sessionStorage.setItem(PENDING_CODE_KEY, match[1].toUpperCase());
        history.replaceState(null, '', '/');
    }
}

function showInviteNotice() {
    const code = sessionStorage.getItem(PENDING_CODE_KEY);

    inviteNotice.textContent = code
        ? `You've been invited to a house (code ${code}). Log in or sign up to join it.`
        : '';
    inviteNotice.hidden = !code;
}

function showTab(name) {
    document.querySelectorAll('.tabs .tab').forEach((tab) => {
        tab.classList.toggle('active', tab.dataset.tab === name);
    });

    document.querySelectorAll('.tab-panel').forEach((panel) => {
        panel.hidden = panel.id !== `tab-${name}`;
    });

    if (name === 'settings') {
        showSettings();
    }
}

function showNoHouse() {
    noHouseView.hidden = false;
    houseView.hidden = true;
    document.getElementById('house-name').textContent = '';

    joinForm.elements.join_code.value = sessionStorage.getItem(PENDING_CODE_KEY) || '';
}

function showHouse(house) {
    sessionStorage.removeItem(PENDING_CODE_KEY);

    document.getElementById('house-name').textContent = house.name;
    document.getElementById('house-code').textContent = house.join_code;
    document.getElementById('invite-link').value = `${location.origin}/join/${house.join_code}`;
    showMembers(house.members);
    loadSubscriptions(house.members);
    loadPayments();
    loadInsights();
    startFeed();
    showTab('overview');

    noHouseView.hidden = true;
    houseView.hidden = false;
}

function showMembers(members) {
    document.getElementById('member-list').replaceChildren(
        ...members.map((member) => listItem(nameTag(member.nickname)))
    );
}

async function loadHouse() {
    // hide both so the last person's house doesn't flash up
    noHouseView.hidden = true;
    houseView.hidden = true;

    const result = await api.house();

    if (!result.ok) {
        showMessage(result.data.error || 'Could not load your house');
        return;
    }

    if (result.data.house) {
        showHouse(result.data.house);
    } else {
        showNoHouse();
    }
}

async function submitHouseForm(event, apiCall) {
    event.preventDefault();
    const result = await apiCall(formValues(event.target));

    if (!result.ok) {
        showMessage(result.data.error || 'Something went wrong');
        return;
    }

    event.target.reset();
    showMessage('');
    showHouse(result.data.house);
}

joinForm.addEventListener('submit', (event) => submitHouseForm(event, api.joinHouse));
createForm.addEventListener('submit', (event) => submitHouseForm(event, api.createHouse));
document.querySelectorAll('.tabs .tab').forEach((tab) => {
    tab.addEventListener('click', () => showTab(tab.dataset.tab));
});

document.getElementById('invite-link').addEventListener('focus', (event) => event.target.select());
