// polls the feed every 5 seconds and reloads the page if someone else changed something

const POLL_SECONDS = 5;

// redis keeps 20, only show 8
const FEED_SHOWN = 8;

let feedCounter = null;
let feedTimer = null;

// "16 Oct, 2:41 pm"
function formatFeedTime(isoTime) {
    return new Date(isoTime).toLocaleString('en-AU', {
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function showFeed(items) {
    const list = document.getElementById('feed-list');

    if (items.length === 0) {
        list.replaceChildren(listItem('Nothing has happened yet'));
        return;
    }

    list.replaceChildren(...items.slice(0, FEED_SHOWN).map((item) => rowItem(
        [styled('', `dot dot-${item.kind}`), item.text],
        styled(formatFeedTime(item.at), 'feed-time')
    )));
}

// doesn't touch the subscription form so a half filled form isn't wiped
async function refreshHouse() {
    const result = await api.house();

    if (result.ok && result.data.house) {
        showMembers(result.data.house.members);
        houseMembers = result.data.house.members;  // used next time the form resets
    }

    loadPayments();
    loadInsights();
    reloadSubscriptions();
}

async function checkFeed(reloadPage) {
    const result = await api.feed(feedCounter === null ? -1 : feedCounter);

    // logged out somewhere else
    if (result.status === 401) {
        stopFeed();
        return;
    }

    if (!result.ok || !result.data.changed) {
        return;
    }

    feedCounter = result.data.seq;
    showFeed(result.data.items);

    if (reloadPage) {
        refreshHouse();
    }
}

// after your own change: update the feed without reloading the page again
// (a second reload could swallow your next click)
function catchUpFeed() {
    checkFeed(false);
}

function startFeed() {
    stopFeed();
    feedCounter = null;
    checkFeed(false);
    feedTimer = setInterval(() => checkFeed(true), POLL_SECONDS * 1000);
}

function stopFeed() {
    clearInterval(feedTimer);
    feedTimer = null;
}
