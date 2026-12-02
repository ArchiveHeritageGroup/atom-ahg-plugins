# Restricted-file test

Checks that no route hands out a closed record's file, its text, its file name or the record itself to someone who may not see it. It covers drafts, embargoes, security classification, donor restriction, ICIP and ODRL. Each case has a published control record, so a route that stops working shows up as a control failure, not as a pass.

Run it on a **throwaway test system only**. `fixtures.php` writes records straight into the database.

## Set up (once per test system)

1. If the ODRL table is missing, create it: `mysql <database> < odrl.sql`.
2. Build the fixtures as root: `php fixtures.php --i-am-a-throwaway-system <atom root> <database> <sample.jpg>`. This writes `fixtures.json`.
3. Write `users.json` (mode 600, never committed) with a researcher, an editor and an administrator login:
   `{"researcher": ["email", "password"], "editor": [...], "admin": [...]}`.
   A role missing from it is reported as not run, never as passed.

## Run

```
python3 run.py http://127.0.0.1 fixtures.json users.json --role anon --out res-anon.json
```

Run each role (`anon`, `researcher`, `editor`, `admin`) separately; they can run side by side. The summary line gives requests, cases, leaks, control failures and errors. The exit code is 1 when a leak or a control failure is found.

Only signed-out and low-privilege roles are judged for leaks. Staff who may see everything are expected to see it.
