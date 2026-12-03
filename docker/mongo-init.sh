#!/usr/bin/env bash
# Runs only against an empty MongoDB data volume (official image behavior).
# Written as a .sh (not .js) init script on purpose: official mongo images
# before MongoDB 6.0 only ship the legacy `mongo` shell, which has no Node.js
# `process` global. A .sh script gets real shell environment variables
# regardless of which mongo image tag (4.4, 5.0, 6.0, 7.0, 8.0 ...) is used.
set -euo pipefail

: "${MONGO_INITDB_DATABASE:?MONGO_INITDB_DATABASE is required}"
: "${MONGO_APP_USER:?MONGO_APP_USER is required}"
: "${MONGO_APP_PASSWORD:?MONGO_APP_PASSWORD is required}"
if [ "$MONGO_APP_PASSWORD" = "CHANGE_ME" ]; then
  echo "MongoDB application credentials are not configured" >&2
  exit 1
fi

# Minimal escaping so the generated JS string literals stay valid.
json_escape() { printf '%s' "$1" | sed 's/\\/\\\\/g; s/"/\\"/g'; }
db_name=$(json_escape "$MONGO_INITDB_DATABASE")
app_user=$(json_escape "$MONGO_APP_USER")
app_password=$(json_escape "$MONGO_APP_PASSWORD")

shell=mongosh
command -v mongosh >/dev/null 2>&1 || shell=mongo
echo "Initializing MongoDB application user and collection with: $shell"

"$shell" "$MONGO_INITDB_DATABASE" <<JS
const app = db.getSiblingDB("$db_name");
app.createUser({
  user: "$app_user",
  pwd: "$app_password",
  roles: [{ role: "readWrite", db: "$db_name" }],
});
app.createCollection("inquiries", {
  validator: {
    \$jsonSchema: {
      bsonType: "object",
      required: ["submission_id", "name", "email", "topic", "message", "consent", "created_at", "expires_at"],
      properties: {
        submission_id: { bsonType: "string", maxLength: 36 },
        name: { bsonType: "string", minLength: 1, maxLength: 120 },
        email: { bsonType: "string", minLength: 3, maxLength: 254 },
        topic: { bsonType: "string", minLength: 1, maxLength: 100 },
        message: { bsonType: "string", minLength: 1, maxLength: 3000 },
        consent: { bsonType: "bool" },
        created_at: { bsonType: "date" },
        expires_at: { bsonType: "date" },
      },
    },
  },
});
app.inquiries.createIndex({ submission_id: 1 }, { unique: true });
app.inquiries.createIndex({ created_at: -1 });
app.inquiries.createIndex({ expires_at: 1 }, { expireAfterSeconds: 0 });
print("Application user and inquiries collection initialized");
JS