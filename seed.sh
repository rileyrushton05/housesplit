#!/bin/bash
# fills an empty HouseSplit with a demo house 
# usage: bash seed.sh http://EXTERNAL_IP
# every demo login uses the password: password123

# stop at the first request that fails
set -e

if [ -z "$1" ]; then
    echo "usage: bash seed.sh http://EXTERNAL_IP"
    exit 1
fi

URL=$1/api/core
PASSWORD=password123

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

# pay_all PERSON - marks everything they owe as paid
pay_all() {
    for payment in $(call "$1" GET /payments | jq -r '.you_owe[].id'); do
        call "$1" POST /payments/paid "{\"id\":$payment}" > /dev/null
    done
    echo "$1 paid everything"
}

RILEY=$(register riley Riley)
SAM=$(register sam Sam)
JORDAN=$(register jordan Jordan)
ALEX=$(register alex Alex)
echo "registered riley, sam, jordan and alex"

CODE=$(call riley POST /house '{"name":"Sherwood St"}' | jq -r '.house.join_code')
call sam POST /house/join "{\"join_code\":\"$CODE\"}" > /dev/null
call jordan POST /house/join "{\"join_code\":\"$CODE\"}" > /dev/null
call alex POST /house/join "{\"join_code\":\"$CODE\"}" > /dev/null
echo "made Sherwood St (code $CODE)"

# start dates in the past so the worker makes a few months of bills straight away
add riley Netflix 2599 2026-05-12 "$SAM,$JORDAN,$ALEX"
add sam "Spotify Family" 2299 2026-06-03 "$RILEY,$JORDAN"
add jordan "Disney+" 1599 2026-08-20 "$RILEY,$SAM,$ALEX"
add riley "Amazon Prime" 999 2026-04-25 "$SAM"
add alex "Xbox Game Pass" 1695 2026-09-01 "$SAM"

# give the worker a few seconds to make the bills
sleep 5

# nobody marks Amazon Prime as used, so it shows "maybe cancel this?"
mark_used riley Netflix
mark_used sam "Spotify Family"
mark_used jordan "Disney+"

# jordan and alex pay up, riley and sam leave theirs so there's something to settle
pay_all jordan
pay_all alex

echo "done, log in as riley / $PASSWORD"
rm -r "$COOKIES"
