#!/usr/bin/env python3
"""A weekend of Fernway traffic through the real routes of the app, so the Logs, Mail, Messenger, and Dumps
pages of the dashboard show what the app itself wrote.

    python3 traffic.py <target-dir> <port>

The app must be served on <port> (seed.sh does it). Each request carries the time of the story in
X-Demo-Now (php/StoryRuntime.php sets the clocks from it) and its member in X-Demo-Member
(php/DemoMember.php signs that member in for the request). The workers run with DEMO_NOW.
"""
import json
import os
import sqlite3
import subprocess
import sys
import urllib.error
import urllib.request
from datetime import datetime, timedelta
from pathlib import Path

KIT = Path(__file__).resolve().parent.parent
TARGET = Path(sys.argv[1]).resolve()
PORT = sys.argv[2]
SHIFT = timedelta(days=int((TARGET / "work" / "demo-shift").read_text().strip() or 0))
DB = sqlite3.connect(TARGET / "fernway" / "var" / "data_dev.db")
DB.row_factory = sqlite3.Row
SQL = "%Y-%m-%d %H:%M:%S"
stats = {}
events = []  # (kind, story time) of every mail and dump, in the order the app kept them
last_message = 0


def at(day, hm):
    return (datetime.fromisoformat(f"2026-{day}T{hm}:00+00:00") + SHIFT)


def stamp_messages(when):
    """Doctrine's transport stamps a message with PHP's own clock: the new ones take the time of the story."""
    global last_message
    for row in q("select id, created_at, available_at from messenger_messages where id > ? order by id", last_message):
        delay = datetime.fromisoformat(row["available_at"]) - datetime.fromisoformat(row["created_at"])
        DB.execute("update messenger_messages set created_at = ?, available_at = ? where id = ?",
                   ((when).strftime(SQL), (when + delay).strftime(SQL), row["id"]))
        last_message = row["id"]
    DB.commit()


def request(method, path, when, member=None):
    req = urllib.request.Request(f"http://127.0.0.1:{PORT}{path}", method=method, data=b"" if method != "GET" else None)
    req.add_header("X-Demo-Now", when.isoformat())
    req.add_header("Accept", "application/json" if method != "GET" else "text/html")
    req.add_header("User-Agent", "Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) Safari/604.1")
    if member:
        req.add_header("X-Demo-Member", str(member))
    try:
        with urllib.request.urlopen(req) as r:
            code = r.status
    except urllib.error.HTTPError as e:
        code = e.code
    stamp_messages(when)
    stats[f"{method} {code}"] = stats.get(f"{method} {code}", 0) + 1
    if method == "POST" and path.endswith("/bookings") and code == 201:
        events.append(("mail", when))
    if method == "GET" and path.endswith("/timetable") and code == 200:
        events.extend([("dumps", when), ("dumps", when)])
    return code


def console(when, *args):
    env = dict(os.environ, DEMO_NOW=when.isoformat(), DEMO_KIT="1", APP_DEBUG="1", MAILER_DSN="null://null")
    subprocess.run([str(KIT / "bin" / "fw"), str(TARGET), *args], env=env, check=True, capture_output=True)
    stamp_messages(when)


def consume(when, transport):
    """One message, by a worker that lives in the story: what is not due by then is put out of its sight."""
    DB.execute("update messenger_messages set queue_name = 'later-' || queue_name where available_at > ?", (when.strftime(SQL),))
    DB.commit()
    console(when, "messenger:consume", transport, "--limit=1", "--time-limit=20")
    DB.execute("update messenger_messages set queue_name = substr(queue_name, 7) where queue_name like 'later-%'")
    DB.commit()


def q(sql, *params):
    return DB.execute(sql, params).fetchall()


def sessions_from(when, studio=None):
    sql = """select s.id, s.capacity, s.starts_at, t.studio_id,
             (select count(*) from booking b where b.class_session_id = s.id and b.status = 'confirmed') booked
             from class_session s join class_type t on t.id = s.class_type_id
             where s.starts_at > ? and s.cancelled = 0 order by s.starts_at"""
    return [dict(r) for r in q(sql, when.strftime(SQL))]


def free_member(session_id, skip=()):
    rows = q("select id from \"user\" where email like '%@members.example' and id not in (select user_id from booking where class_session_id = ?) "
             "and id not in (select user_id from waitlist_entry where class_session_id = ?) order by (id * 37 + ?) % 61", session_id, session_id, session_id)
    return next(r["id"] for r in rows if r["id"] not in skip)


def main():
    t = at("10-09", "07:55")
    request("GET", "/studios/tidal-yoga/timetable", t)

    # Friday to Sunday: bookings into next week's classes, spread over the days.
    upcoming = [s for s in sessions_from(at("10-12", "06:00")) if s["capacity"] - s["booked"] >= 4]
    lily = q("select id from \"user\" where email = 'lily.parker@members.example'")[0]["id"]
    times = [at("10-09", "08:12")] + [at("10-09", "08:20") + timedelta(minutes=97 * i) for i in range(21)]
    for i, when in enumerate(times):
        session = upcoming[(i * 5) % len(upcoming)]
        member = lily if i == 0 else free_member(session["id"])
        request("POST", f"/sessions/{session['id']}/bookings", when, member)

    # A class with three spots left: the booking that leaves two warns the studio.
    three = next(s for s in sessions_from(at("10-12", "06:00")) if s["capacity"] - s["booked"] == 3)
    request("POST", f"/sessions/{three['id']}/bookings", at("10-10", "15:03"), free_member(three["id"]))

    # A full class: seven members try anyway on Saturday morning.
    full = next(s for s in sessions_from(at("10-12", "06:00")) if s["booked"] >= s["capacity"] and q("select 1 from waitlist_entry where class_session_id = ?", s["id"]))
    for i in range(7):
        request("POST", f"/sessions/{full['id']}/bookings", at("10-10", "08:41") + timedelta(minutes=23 * i + i * i), free_member(full["id"]))

    # A double tap on the same class.
    twice = upcoming[3]
    member = free_member(twice["id"])
    request("POST", f"/sessions/{twice['id']}/bookings", at("10-10", "18:58"), member)
    request("POST", f"/sessions/{twice['id']}/bookings", at("10-10", "18:58").replace(second=1), member)

    # Saturday 12:15 classes: check-ins at the door, and two late cancellations of the 18:30 ones.
    saturday = [dict(r) for r in q("select b.id, b.user_id, s.starts_at from booking b join class_session s on s.id = b.class_session_id "
                                   "where s.starts_at = ? and b.status = 'confirmed' order by b.id", at("10-10", "12:15").strftime(SQL))]
    for i, b in enumerate(saturday[:6]):
        request("POST", f"/bookings/{b['id']}/check-in", at("10-10", "12:02") + timedelta(minutes=2 * i), b["user_id"])
    monday = [dict(r) for r in q("select b.id, b.user_id from booking b join class_session s on s.id = b.class_session_id "
                                 "where s.starts_at = ? and b.status = 'confirmed' order by b.id", at("10-12", "07:00").strftime(SQL))]
    for i, b in enumerate(monday[:2]):
        request("DELETE", f"/bookings/{b['id']}", at("10-12", "06:10") + timedelta(minutes=17 * i), b["user_id"])

    # Cancellations in good time; one of a full class promotes its waitlist.
    later = [dict(r) for r in q("select b.id, b.user_id, b.class_session_id from booking b join class_session s on s.id = b.class_session_id "
                                "where s.starts_at > ? and b.status = 'confirmed' and s.id != ? order by s.starts_at desc limit 4", at("10-14", "00:00").strftime(SQL), full["id"])]
    for i, b in enumerate(later[:3]):
        request("DELETE", f"/bookings/{b['id']}", at("10-10", "15:10") + timedelta(hours=2 * i, minutes=7 * i), b["user_id"])
    for i in range(2):
        request("POST", f"/sessions/{full['id']}/waitlist", at("10-10", "21:05") + timedelta(minutes=9 * i), free_member(full["id"]))
    victim = q("select id, user_id from booking where class_session_id = ? and status = 'confirmed' order by id limit 1", full["id"])[0]
    request("DELETE", f"/bookings/{victim['id']}", at("10-11", "07:40"), victim["user_id"])
    consume(at("10-11", "07:41"), "waitlist")
    events.extend([("dumps", at("10-11", "07:41")), ("mail", at("10-11", "07:41"))])

    # Another full class loses a member on Sunday evening: its promotion waits for a worker.
    other = next(s for s in sessions_from(at("10-12", "06:00")) if s["id"] != full["id"] and s["booked"] >= s["capacity"] and q("select 1 from waitlist_entry where class_session_id = ?", s["id"]))
    victim = q("select id, user_id from booking where class_session_id = ? and status = 'confirmed' order by id limit 1", other["id"])[0]
    request("DELETE", f"/bookings/{victim['id']}", at("10-11", "19:45"), victim["user_id"])

    # The Stripe customer sync of two new members fails: the key is not live yet.
    for i, member in enumerate([lily, free_member(full["id"])]):
        console(at("10-11", "17:42") + timedelta(minutes=3 * i), "fernway:demo-dispatch", str(member))
        consume(at("10-11", "17:42") + timedelta(minutes=3 * i, seconds=4), "async")

    request("GET", "/studios/tidal-yoga/timetable", at("10-11", "20:28"))
    (TARGET / "work" / "traffic-events.json").write_text(json.dumps([(k, w.isoformat()) for k, w in events]))
    print("traffic:", json.dumps(stats))


if __name__ == "__main__":
    main()
