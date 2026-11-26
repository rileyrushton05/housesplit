const STATUS_LABELS = {
    unpaid: 'Unpaid',
    overdue: 'Overdue',
    paid: 'Paid',
};

// '2026-10-01' -> '1 Oct 2026'. T00:00:00 so it's local time, not UTC (which can be a day off)
function formatDate(date) {
    return new Date(`${date}T00:00:00`).toLocaleDateString('en-AU', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function totalCents(payments) {
    return payments.reduce((total, payment) => total + payment.amount_cents, 0);
}

function statusTag(status) {
    const tag = document.createElement('span');
    tag.className = `status status-${status}`;
    tag.textContent = STATUS_LABELS[status];
    return tag;
}

// mark paid / undo button
function paymentButton(label, apiCall, paymentId, className = 'small') {
    const button = document.createElement('button');

    button.type = 'button';
    button.className = className;
    button.textContent = label;
    button.addEventListener('click', async () => {
        // disable straight away so it can't be double clicked
        button.disabled = true;
        button.textContent = 'Saving…';

        const result = await apiCall({ id: paymentId });

        if (!result.ok) {
            button.disabled = false;
            button.textContent = label;
            showMessage(result.data.error || 'Something went wrong');
            return;
        }

        showMessage('');
        refreshPayments();
    });

    return button;
}

// text on the left, tags/buttons on the right
function rowItem(textParts, ...endParts) {
    const item = document.createElement('li');
    const label = document.createElement('span');
    const end = document.createElement('span');

    label.append(...textParts);
    end.className = 'row-end';
    end.append(...endParts);

    item.append(label, end);
    return item;
}

function summaryItem(payment, textParts, buttonLabel) {
    const button = paymentButton(buttonLabel, api.markPaid, payment.id);
    return rowItem(textParts, statusTag(payment.status), button);
}

// " for Netflix · 12 Oct 2026"
function billParts(payment) {
    return [' for ', styled(payment.subscription_name, 'name'),
        styled(` · ${formatDate(payment.period_start)}`, 'date')];
}

function showYouOwe(payments) {
    const items = payments.map((payment) => summaryItem(
        payment,
        [styled(formatMoney(payment.amount_cents), 'money bad'), ' to ', nameTag(payment.nickname),
            ...billParts(payment)],
        'I paid'
    ));

    if (items.length === 0) {
        items.push(listItem("You're all paid up"));
    }

    document.getElementById('you-owe-list').replaceChildren(...items);
    document.getElementById('you-owe-total').textContent = formatMoney(totalCents(payments));
}

function showOwedToYou(payments) {
    const items = payments.map((payment) => summaryItem(
        payment,
        [nameTag(payment.nickname), ' owes ', styled(formatMoney(payment.amount_cents), 'money good'),
            ...billParts(payment)],
        'Got it'
    ));

    if (items.length === 0) {
        items.push(listItem('Nobody owes you anything'));
    }

    document.getElementById('owed-to-you-list').replaceChildren(...items);
    document.getElementById('owed-to-you-total').textContent = formatMoney(totalCents(payments));
}

async function loadPayments() {
    const result = await api.payments();

    if (!result.ok) {
        showMessage(result.data.error || 'Could not load payments');
        return;
    }

    showYouOwe(result.data.you_owe);
    showOwedToYou(result.data.owed_to_you);
}

function refreshPayments() {
    loadPayments();
    loadInsights();
    catchUpFeed();

    document.querySelectorAll('.history:not([hidden])').forEach((panel) => {
        loadHistory(panel, panel.dataset.subscriptionId);
    });
}

// one person's share in a cycle, with a button if you can change it
function historyPayment(payment) {
    const paidText = payment.paid_at ? ` · paid ${formatDate(payment.paid_at.slice(0, 10))}` : '';
    const textParts = [nameTag(payment.nickname), ' ', styled(formatMoney(payment.amount_cents), 'money'),
        styled(paidText, 'date')];
    const item = rowItem(textParts, statusTag(payment.status));
    const end = item.querySelector('.row-end');

    if (payment.can_change && payment.status === 'paid') {
        end.append(paymentButton('Undo', api.undoPaid, payment.id, 'secondary small'));
    } else if (payment.can_change) {
        end.append(paymentButton('Mark paid', api.markPaid, payment.id));
    }

    return item;
}

function historyUsage(cycle, canMarkUsed) {
    const line = textLine(cycle.used_by.length > 0
        ? `✓ Used by ${namesList(cycle.used_by)}`
        : 'Nobody marked it as used');

    line.className = cycle.used_by.length > 0 ? 'usage used' : 'usage';

    if (canMarkUsed) {
        line.append(usageButton(cycle.id, cycle.used_by_me));
    }

    return line;
}

function historyCycle(cycle, canMarkUsed) {
    const box = document.createElement('div');
    const heading = document.createElement('p');
    const list = document.createElement('ul');

    box.className = 'cycle';
    heading.className = 'cycle-heading';
    heading.textContent = `${formatDate(cycle.period_start)} to ${formatDate(cycle.period_end)}`
        + ` · ${formatMoney(cycle.cost_cents)} · due ${formatDate(cycle.due_date)}`;
    list.className = 'rows';
    list.append(...cycle.payments.map(historyPayment));

    box.append(heading, historyUsage(cycle, canMarkUsed), list);
    return box;
}

async function loadHistory(panel, subscriptionId) {
    const result = await api.paymentHistory(subscriptionId);

    if (!result.ok) {
        showMessage(result.data.error || 'Could not load the history');
        return;
    }

    if (result.data.cycles.length === 0) {
        panel.replaceChildren(textLine('No bills yet.'));
    } else {
        panel.replaceChildren(...result.data.cycles.map(
            (cycle) => historyCycle(cycle, result.data.can_mark_used)
        ));
    }
}

// History button and its panel. startOpen keeps it open when the cards redraw
function historyParts(subscription, startOpen) {
    const button = document.createElement('button');
    const panel = document.createElement('div');

    button.type = 'button';
    button.className = 'secondary small';
    button.textContent = 'History';

    panel.className = 'history';
    panel.dataset.subscriptionId = subscription.id;
    panel.hidden = true;

    button.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        button.textContent = panel.hidden ? 'History' : 'Hide history';

        if (!panel.hidden) {
            loadHistory(panel, subscription.id);
        }
    });

    if (startOpen) {
        panel.hidden = false;
        button.textContent = 'Hide history';
        loadHistory(panel, subscription.id);
    }

    return { button, panel };
}
