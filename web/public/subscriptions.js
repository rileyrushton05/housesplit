const subscriptionList  = document.getElementById('subscription-list');
const subscriptionForm  = document.getElementById('subscription-form');
const memberChoices     = document.getElementById('subscription-members');
const stopEditingButton = document.getElementById('stop-editing');
const formCard          = document.getElementById('subscription-form-card');

const CYCLE_WORDS = {
    weekly: 'week',
    monthly: 'month',
    yearly: 'year',
};

// picked by id so each card keeps its colour
const CARD_COLOURS = ['#4f46e5', '#0891b2', '#16a34a', '#d97706', '#db2777', '#7c3aed'];

let houseMembers = [];

// 2299 -> $22.99
function formatMoney(cents) {
    return `$${(cents / 100).toFixed(2)}`;
}

// round because 22.99 * 100 = 2298.9999...
function dollarsToCents(dollars) {
    return Math.round(Number(dollars) * 100);
}

// local date, toISOString uses UTC which is yesterday before 10am in Brisbane
function todayString() {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

// you're always on your own subscription so your box is locked
function showMemberChoices(checkedIds) {
    memberChoices.replaceChildren();

    houseMembers.forEach((member) => {
        const label = document.createElement('label');
        const box = document.createElement('input');
        const isMe = member.id === currentUser.id;

        box.type = 'checkbox';
        box.name = 'member_ids';
        box.value = member.id;
        box.checked = isMe || checkedIds.includes(member.id);
        box.disabled = isMe;

        label.append(box, ` ${member.nickname}${isMe ? ' (you)' : ''}`);
        memberChoices.append(label);
    });
}

function resetSubscriptionForm() {
    subscriptionForm.reset();
    subscriptionForm.elements.id.value = '';
    subscriptionForm.elements.start_date.value = todayString();
    subscriptionForm.elements.billing_cycle.disabled = false;
    subscriptionForm.elements.start_date.disabled = false;

    document.getElementById('subscription-form-title').textContent = 'Add a subscription';
    document.getElementById('subscription-submit').textContent = 'Add subscription';

    showMemberChoices([]);
}

function openSubscriptionForm() {
    formCard.hidden = false;
    formCard.scrollIntoView({ behavior: 'smooth' });
}

function closeSubscriptionForm() {
    resetSubscriptionForm();
    formCard.hidden = true;
}

// cycle and start date are locked since they can't be edited
function startEditing(subscription) {
    subscriptionForm.elements.id.value = subscription.id;
    subscriptionForm.elements.name.value = subscription.name;
    subscriptionForm.elements.cost.value = (subscription.cost_cents / 100).toFixed(2);
    subscriptionForm.elements.billing_cycle.value = subscription.billing_cycle;
    subscriptionForm.elements.start_date.value = subscription.start_date;
    subscriptionForm.elements.billing_cycle.disabled = true;
    subscriptionForm.elements.start_date.disabled = true;

    document.getElementById('subscription-form-title').textContent = `Edit ${subscription.name}`;
    document.getElementById('subscription-submit').textContent = 'Save changes';

    showMemberChoices(subscription.members.map((member) => member.id));
    openSubscriptionForm();
}

function namesList(people) {
    return people.map((person) => person.nickname).join(', ');
}

function textLine(text) {
    const line = document.createElement('p');
    line.textContent = text;
    return line;
}

function usageButton(cycleId, usedByMe) {
    const button = document.createElement('button');

    button.type = 'button';
    button.className = 'secondary small';
    button.textContent = usedByMe ? 'Unmark used' : 'I used it';
    button.addEventListener('click', async () => {
        // disable straight away so it can't be double clicked
        button.disabled = true;

        const result = await api.toggleUsage({ cycle_id: cycleId });

        if (!result.ok) {
            button.disabled = false;
            showMessage(result.data.error || 'Something went wrong');
            return;
        }

        showMessage('');
        reloadSubscriptions();
    });

    return button;
}

function usageLine(subscription) {
    const cycle = subscription.current_cycle;
    const line = textLine(cycle.used_by.length > 0
        ? `✓ Used this cycle by ${namesList(cycle.used_by)}`
        : 'Nobody has marked this cycle as used yet');

    line.className = cycle.used_by.length > 0 ? 'usage used' : 'usage';

    if (subscription.is_member) {
        line.append(usageButton(cycle.id, cycle.used_by_me));
    }

    return line;
}

function cardHeading(subscription) {
    const head = document.createElement('div');
    const title = document.createElement('strong');
    const price = document.createElement('span');

    head.className = 'card-head';
    title.textContent = subscription.name;
    price.className = 'price';
    const cycleWord = CYCLE_WORDS[subscription.billing_cycle];
    price.textContent = `${formatMoney(subscription.cost_cents)} / ${cycleWord}`;

    if (!subscription.is_active) {
        price.textContent = 'Cancelled';
    }

    head.append(title, price);
    return head;
}

// e.g. "Paid by Riley · first bill 12 May 2026"
function detailLine(...parts) {
    const line = document.createElement('p');
    line.append(...parts);
    return line;
}

function subscriptionCard(subscription, isFlagged, historyOpen) {
    const item = document.createElement('li');
    const history = historyParts(subscription, historyOpen);
    const buttons = document.createElement('div');

    item.className = subscription.is_active ? 'card subscription' : 'card subscription cancelled';
    // used for the left border and price in style.css
    item.style.setProperty('--card-colour', CARD_COLOURS[subscription.id % CARD_COLOURS.length]);

    item.append(
        cardHeading(subscription),
        detailLine('Paid by ', nameTag(subscription.owner_nickname),
            ' · first bill ', styled(formatDate(subscription.start_date), 'name')),
        detailLine('Split between ', styled(namesList(subscription.members), 'name'),
            ' · ', styled(`${formatMoney(subscription.share_cents)} each`, 'share'))
    );

    if (isFlagged) {
        const flag = textLine('Nobody has marked this as used for the last few bills. Maybe cancel it?');
        flag.className = 'flag';
        item.append(flag);
    }

    // no cycle yet = first bill hasn't arrived
    if (subscription.is_active && subscription.current_cycle) {
        item.append(usageLine(subscription));
    }

    // only the owner can edit/cancel
    buttons.className = 'actions';
    buttons.append(history.button);

    if (subscription.is_active && subscription.is_owner) {
        buttons.append(...ownerButtons(subscription));
    }

    item.append(buttons, history.panel);
    return item;
}

function ownerButtons(subscription) {
    const editButton = document.createElement('button');
    const cancelButton = document.createElement('button');

    editButton.type = 'button';
    editButton.className = 'secondary small';
    editButton.textContent = 'Edit';
    editButton.addEventListener('click', () => startEditing(subscription));

    cancelButton.type = 'button';
    cancelButton.className = 'danger small';
    cancelButton.textContent = 'Cancel subscription';
    cancelButton.addEventListener('click', () => cancelSubscription(subscription));

    return [editButton, cancelButton];
}

// still shows the subscriptions if insights-api is down, just without flags
async function loadCancelFlags() {
    const result = await api.cancelFlags();
    return result.ok ? result.data.flagged : [];
}

function openHistoryIds() {
    return Array.from(document.querySelectorAll('.history:not([hidden])'))
        .map((panel) => Number(panel.dataset.subscriptionId));
}

async function showSubscriptions(subscriptions) {
    // keep open history panels open after redrawing
    const openIds = openHistoryIds();
    const flaggedIds = await loadCancelFlags();

    subscriptionList.replaceChildren(...subscriptions.map((subscription) => subscriptionCard(
        subscription,
        flaggedIds.includes(subscription.id),
        openIds.includes(subscription.id)
    )));
    document.getElementById('no-subscriptions').hidden = subscriptions.length > 0;
}

async function reloadSubscriptions() {
    const result = await api.subscriptions();

    if (!result.ok) {
        showMessage(result.data.error || 'Could not load subscriptions');
        return;
    }

    showSubscriptions(result.data.subscriptions);
}

async function loadSubscriptions(members) {
    houseMembers = members;
    closeSubscriptionForm();
    reloadSubscriptions();
}

// formValues only keeps one checkbox per name
function checkedMemberIds() {
    return Array.from(memberChoices.querySelectorAll('input:checked:not(:disabled)'))
        .map((box) => Number(box.value));
}

async function submitSubscriptionForm(event) {
    event.preventDefault();

    const values = formValues(subscriptionForm);
    const isEditing = values.id !== '';
    const body = {
        name: values.name,
        cost_cents: dollarsToCents(values.cost),
        member_ids: checkedMemberIds(),
    };

    if (isEditing) {
        body.id = Number(values.id);
    } else {
        body.billing_cycle = values.billing_cycle;
        body.start_date = values.start_date;
    }

    const result = isEditing
        ? await api.editSubscription(body)
        : await api.addSubscription(body);

    if (!result.ok) {
        showMessage(result.data.error || 'Something went wrong');
        return;
    }

    showMessage('');
    closeSubscriptionForm();
    showSubscriptions(result.data.subscriptions);
    catchUpFeed();

    // give the worker a second to make the first bills
    if (!isEditing) {
        setTimeout(() => {
            loadPayments();
            loadInsights();
            reloadSubscriptions();
        }, 1000);
    }
}

async function cancelSubscription(subscription) {
    if (!confirm(`Cancel ${subscription.name}? Its payment history is kept.`)) {
        return;
    }

    const result = await api.cancelSubscription({ id: subscription.id });

    if (!result.ok) {
        showMessage(result.data.error || 'Something went wrong');
        return;
    }

    showMessage('');
    closeSubscriptionForm();
    showSubscriptions(result.data.subscriptions);
    catchUpFeed();
}

subscriptionForm.addEventListener('submit', submitSubscriptionForm);
stopEditingButton.addEventListener('click', closeSubscriptionForm);
document.getElementById('open-add-form').addEventListener('click', () => {
    resetSubscriptionForm();
    openSubscriptionForm();
});
