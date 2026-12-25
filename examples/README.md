# Examples

| Script | Shows | Needs server? |
|---|---|---|
| `custom-storage.php` | the scenarios of every storage against the core's `InMemoryIdempotencyStorage`, then against a storage whose `store()` is an upsert, with the violations it reports | no |

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/custom-storage.php
```
