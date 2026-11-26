const UNAVAILABLE = 'Not available right now';

// parts go in one span so the flex row doesn't spread them apart
function listItem(...parts) {
    const item = document.createElement('li');
    const text = document.createElement('span');

    text.append(...parts);
    item.append(text);
    return item;
}

// green if owed money, red if they owe
function balanceItem(person) {
    if (person.balance_cents > 0) {
        return listItem(nameTag(person.nickname), ' gets back ',
            styled(formatMoney(person.balance_cents), 'money good'));
    }

    return listItem(nameTag(person.nickname), ' owes ',
        styled(formatMoney(-person.balance_cents), 'money bad'));
}

// skip people who are square
function showBalances(balances) {
    const items = balances
        .filter((person) => person.balance_cents !== 0)
        .map(balanceItem);

    document.getElementById('balance-list').replaceChildren(...items);
}

// "Sam → Riley $12.00"
function showSettlements(settlements) {
    const items = settlements.map((settlement) => listItem(
        nameTag(settlement.from.nickname),
        styled(' → ', 'arrow'),
        nameTag(settlement.to.nickname),
        ' ',
        styled(formatMoney(settlement.amount_cents), 'money accent')
    ));

    if (items.length === 0) {
        items.push(listItem('Everyone is square'));
    }

    document.getElementById('settlement-list').replaceChildren(...items);
}

async function loadBalances() {
    const result = await api.balances();

    if (!result.ok) {
        document.getElementById('balance-list').replaceChildren();
        document.getElementById('settlement-list').replaceChildren(listItem(UNAVAILABLE));
        return;
    }

    showBalances(result.data.balances);
    showSettlements(result.data.settlements);
}

// '2026-10' becomes 'Oct'
function monthLabel(month) {
    return new Date(`${month}-01T00:00:00`).toLocaleDateString('en-AU', { month: 'short' });
}

function showTrendChart(months) {
    const canvas = document.getElementById('trend-chart');

    // remove the old chart first, Chart.js won't reuse a canvas
    const oldChart = Chart.getChart(canvas);
    if (oldChart) {
        oldChart.destroy();
    }

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: months.map((month) => monthLabel(month.month)),
            datasets: [{
                label: 'House spend',
                data: months.map((month) => month.total_cents / 100),
                backgroundColor: '#4f46e5',  // the --accent colour in style.css
                borderRadius: 6,
            }],
        },
        options: {
            // fill .chart-box
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { callback: (value) => `$${value}` } },
            },
        },
    });
}

async function loadSpending() {
    const result = await api.spending();
    const total = document.getElementById('this-month-total');

    if (!result.ok) {
        total.textContent = UNAVAILABLE;
        return;
    }

    total.textContent = formatMoney(result.data.this_month_cents);
    showTrendChart(result.data.months);
}

async function loadShameBoard() {
    const result = await api.shameBoard();
    const board = document.getElementById('shame-board');

    if (!result.ok) {
        board.replaceChildren(listItem(UNAVAILABLE));
        return;
    }

    // slowest payer in red
    const items = result.data.board.map((row, index) => listItem(
        nameTag(row.nickname),
        ' ',
        styled(`${row.average_days} days`, index === 0 ? 'money bad' : 'money')
    ));

    if (items.length === 0) {
        items.push(listItem('No bills yet'));
    }

    board.replaceChildren(...items);
}

// loaded separately so one slow section doesn't hold up the rest
function loadInsights() {
    loadBalances();
    loadSpending();
    loadShameBoard();
}
