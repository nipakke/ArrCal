---
status: idea
blocked-by: [flat-calendar-api]
---

# Real queue status

Show real "Queued" and "Downloading" statuses. Call `/api/v3/queue/details` for each instance and match by movie or episode id. Cache it briefly (about 30 seconds) under its own key. A queue failure must not hide the calendar.

Being in the queue does not mean downloading: records can also be paused, completed, failed or delayed, so map their `status` field.

## Open decisions

- Build this at all? Recommendation: yes. Until then `phase-1-fixes` removes the empty "Queued" filter.

## Steps

- [ ] Fetch and cache the queue per instance
- [ ] Add the statuses following "Add a media status" in the `arrcal-backend` skill
