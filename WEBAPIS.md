# Web APIs

Webloyer provides Web APIs, for example to deploy from a CI pipeline or a Git hook.

## Protocol

The Web APIs use the [JSON-RPC 2.0](http://www.jsonrpc.org/specification) protocol (single and batch requests).<br>
Call them with a **POST** HTTP request and a JSON body.

## Endpoint

```
/api/v1/jsonrpc
```

## Authentication

Send your API token in an `Authorization: Bearer` header (tokens in the query string or body are rejected).<br>
An administrator generates it from **Users → (user) → Regenerate API token**. The token is shown only once
(only its SHA-256 hash is stored): store it in your CI secrets.

The caller needs a role allowed to run deployments (administrator, developer or moderator).
Requests are rate limited to 60 per minute per token.

## API Reference

The methods below take one parameter, `project_id` (integer). For compatibility, the
`jsonrpc@deploy` / `jsonrpc.deploy` notation is accepted as well.

| Method | Description |
| --- | --- |
| `deploy` | Deploy a project. |
| `rollback` | Roll back a project to the previous release. |
| `unlock` | Unlock a project (`deploy:unlock`). |

The result is the queued deployment. Its `status` is `null` while pending; follow it in the UI.

#### Example Request

```
curl -X POST \
  -H "Authorization: Bearer $WEBLOYER_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"deploy","params":{"project_id":1}}' \
  https://webloyer.example.com/api/v1/jsonrpc
```

#### Example Response

```json
{"jsonrpc":"2.0","result":{"id":11,"project_id":1,"number":11,"task":"deploy","status":null,"message":null,"user_id":1,"created_at":"2026-12-02T10:25:31.000000Z","updated_at":"2026-12-02T10:25:31.000000Z"},"id":1}
```

#### Errors

| Code | Meaning |
| --- | --- |
| -32700 | Parse error (invalid JSON) |
| -32600 | Invalid request |
| -32601 | Unknown method |
| -32602 | Invalid or unknown `project_id` |
| -32001 | Missing or invalid API token (HTTP 401) |
| -32003 | Your role cannot run deployments |
