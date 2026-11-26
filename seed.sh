#!/bin/bash
# fills an empty HouseSplit with a demo house that looks a few months old.
# every date is worked out from today, so the demo never goes out of date.
#
# usage: bash seed.sh URL [docker|kubectl]
#   local:  bash seed.sh http://localhost:8080          (run from the repo folder)
#   GKE:    bash seed.sh http://EXTERNAL_IP kubectl
# needs curl and jq. every demo login uses the password: password123

# stop at the first command that fails
set -e

if [ -z "$1" ]; then
    echo "usage: bash seed.sh URL [docker|kubectl]"
    exit 1
fi

URL=$1/api/core
MODE=${2:-docker}
PASSWORD=password123

if [ "$MODE" != docker ] && [ "$MODE" != kubectl ]; then
    echo "the second argument must be docker or kubectl"
    exit 1
fi

# one cookie file per person so each stays logged in
COOKIES=$(mktemp -d)

# call PERSON METHOD PATH [JSON]
call() {
    if [ -n "$4" ]; then
        curl -sf -b "$COOKIES/$1" -c "$COOKIES/$1" -H 'Content-Type: application/json' -X "$2" "$URL$3" -d "$4"
    else
        curl -sf -b "$COOKIES/$1" -c "$COOKIES/$1" -X "$2" "$URL$3"
    fi
}

# runs the sql on stdin in the db container. the single quotes mean the
# MARIADB_* variables are filled in inside the container, not here
db() {
    local login='mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -N'

    if [ "$MODE" = kubectl ]; then
        kubectl exec -i db-0 -- sh -c "$login"
    else
        docker compose exec -T db sh -c "$login"
    fi
}

redis_cli() {
    if [ "$MODE" = kubectl ]; then
        kubectl exec deploy/redis -- redis-cli "$@"
    else
        docker compose exec -T redis redis-cli "$@"
    fi
}

# ago MONTHS DAYS: the date that long before today. done in mariadb so the
# month maths matches how the worker works out bill dates
ago() {
    echo "SELECT DATE_SUB(DATE_SUB(CURDATE(), INTERVAL $2 DAY), INTERVAL $1 MONTH);" | db
}

# register USERNAME NICKNAME, prints the new user's id
register() {
    call "$1" POST /register "{\"username\":\"$1\",\"password\":\"$PASSWORD\",\"nickname\":\"$2\"}" | jq -r '.user.id'
}

# add OWNER NAME COST_CENTS START_DATE MEMBER_IDS
add() {
    call "$1" POST /subscriptions "{\"name\":\"$2\",\"cost_cents\":$3,\"billing_cycle\":\"monthly\",\"start_date\":\"$4\",\"member_ids\":[$5]}" > /dev/null
    echo "added $2"
}

# mark_used PERSON NAME - ticks "I used it" on the last 2 finished bills so it doesn't get the cancel flag
mark_used() {
    local id=$(call "$1" GET /subscriptions | jq -r ".subscriptions[] | select(.name == \"$2\") | .id")
    for cycle in $(call "$1" GET "/payments/history?subscription_id=$id" | jq -r '.cycles[1:3][].id'); do
        call "$1" POST /usage/toggle "{\"cycle_id\":$cycle}" > /dev/null
    done
    echo "$1 used $2"
}

# pay PERSON old|new [NAME...] - pays their bills from before this month (old) or
# this month's bills (new), leaving any bills for the subscriptions named after it
pay() {
    local person=$1 which=$2
    shift 2
    local skip=$(jq -nc '$ARGS.positional' --args "$@")

    for payment in $(call "$person" GET /payments | jq -r --arg cutoff "$THIS_MONTH" --arg which "$which" \
        --argjson skip "$skip" '.you_owe[]
            | select((.period_start < $cutoff) == ($which == "old"))
            | select(.subscription_name | IN($skip[]) | not)
            | .id'); do
        call "$person" POST /payments/paid "{\"id\":$payment}" > /dev/null
    done
    echo "$person paid their $which bills"
}

# bills that started after this are "this month's". every bill below started at most
# 25 days ago this month, and the one before it at least 28 days ago, so 27 splits them
THIS_MONTH=$(ago 0 27)

RILEY=$(register riley Riley)
SAM=$(register sam Sam)
JORDAN=$(register jordan Jordan)
ALEX=$(register alex Alex)
echo "registered riley, sam, jordan and alex"

HOUSE=$(call riley POST /house '{"name":"Sherwood St"}')
CODE=$(echo "$HOUSE" | jq -r '.house.join_code')
HOUSE_ID=$(echo "$HOUSE" | jq -r '.house.id')
call sam POST /house/join "{\"join_code\":\"$CODE\"}" > /dev/null
call jordan POST /house/join "{\"join_code\":\"$CODE\"}" > /dev/null
call alex POST /house/join "{\"join_code\":\"$CODE\"}" > /dev/null
echo "made Sherwood St (code $CODE)"

# start dates in the past so the worker makes a few months of bills straight away.
# the days pick where this month's bill falls: Netflix's was due over a week ago,
# Disney+ and Amazon Prime were billed in the last day or two so they aren't due yet
add riley "Amazon Prime" 999 "$(ago 7 0)" "$SAM"
add riley Netflix 2599 "$(ago 6 12)" "$SAM,$JORDAN,$ALEX"
add sam "Spotify Family" 2299 "$(ago 5 20)" "$RILEY,$JORDAN"
add jordan "Disney+" 1599 "$(ago 3 1)" "$RILEY,$SAM,$ALEX"
add alex "Xbox Game Pass" 1695 "$(ago 2 25)" "$SAM"

# give the worker a few seconds to make the bills
sleep 5

# nobody marks Amazon Prime as used, so it shows "maybe cancel this?"
mark_used riley Netflix
mark_used sam "Spotify Family"
mark_used jordan "Disney+"
mark_used alex "Xbox Game Pass"

# everyone has paid everything from before this month
for person in riley sam jordan alex; do
    pay $person old
done

# start the activity feed fresh so it only shows this month's payments
redis_cli DEL "house:$HOUSE_ID:feed" > /dev/null

# this month: Sam leaves Netflix (so it goes overdue), Disney+ and Amazon Prime,
# Riley leaves Disney+, so the settle up has something to show
pay sam new Netflix "Disney+" "Amazon Prime"
pay riley new "Disney+"
pay jordan new
pay alex new

# the api stamps payments with today's date, so spread them out like they were paid
# over time: Jordan pays fastest and Sam slowest, which orders the shame board
db <<SQL
UPDATE payments p
  JOIN billing_cycles c ON c.id = p.cycle_id
  JOIN subscriptions s ON s.id = c.subscription_id
  JOIN users u ON u.id = p.user_id
   SET p.paid_at = LEAST(NOW(), TIMESTAMP(
           DATE_ADD(c.period_start, INTERVAL
               CASE u.username WHEN 'jordan' THEN 0 WHEN 'alex' THEN 1 WHEN 'riley' THEN 2 ELSE 5 END
               + c.id % 3 DAY),
           '19:30:00'))
 WHERE p.status = 'paid' AND s.house_id = $HOUSE_ID;
SQL

# the balances and shame board were cached before the dates changed
redis_cli DEL "house:$HOUSE_ID:balances" "house:$HOUSE_ID:shame" > /dev/null

echo "done, log in as riley / $PASSWORD"
rm -r "$COOKIES"
