# Webhooks

Webloyer provides GitHub and Bitbucket push webhooks that deploy a project when its **stage** branch is pushed.

A webhook is enabled only when its **secret** is set in the project (section *Webhooks*): requests to a project
without a secret are rejected with HTTP 403, and requests that are not signed with the secret with HTTP 401.
The stored secret is never shown again: leave the field empty to keep it, or use the *Disable* toggle to remove it.
The "execute by" user must have a role allowed to deploy (HTTP 403 otherwise).

## GitHub

1. In the project, set **GitHub secret** and **GitHub: execute by** (the user recorded as the deployer).
2. In the GitHub repository, add a webhook:
   * Payload URL: `https://<webloyer>/api/webhook/github/v1/projects/<project_id>/deployments`
     (shown under the secret field)
   * Content type: `application/json`
   * Secret: the same secret
   * Events: *Just the push event*

Requests are verified with the `X-Hub-Signature-256` header (`X-Hub-Signature` is accepted too).

## Bitbucket

1. In the project, set **Bitbucket secret** and **Bitbucket: execute by**. Pushes made by a Bitbucket user whose
   nickname matches a Webloyer user **Bitbucket nickname** are recorded as that user.
2. In the Bitbucket repository, add a webhook:
   * URL: `https://<webloyer>/api/webhook/bitbucket/v1/projects/<project_id>/deployments`
   * Secret: the same secret (Bitbucket then signs requests with `X-Hub-Signature`)
   * Trigger: *Repository push*

For older setups the base64 encoded secret can still be passed in the `secret` query string parameter
(e.g. `...?secret=ZGVwbG95a2V5` for `deploykey`), but a signed webhook is recommended since the URL ends up in logs.

The same push delivered more than once within a minute is ignored.
