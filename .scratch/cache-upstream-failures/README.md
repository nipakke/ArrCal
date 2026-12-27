---
status: idea
---

# Cache upstream failures briefly

A failed Radarr or Sonarr call is not cached, so every page load and retry calls the failing service again. Cache failures too, with a much shorter TTL than `CACHE_TTL`.

The error must still reach `services[*].error` when it comes from the cache. `ApiCache` has one TTL for all entries, so it needs a TTL per entry.

When built, update the failure line in the `arrcal-backend` skill.
