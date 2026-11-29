// This file runs only when the MongoDB data volume is empty.
const database = process.env.MONGO_INITDB_DATABASE;
const username = process.env.MONGO_APP_USER;
const password = process.env.MONGO_APP_PASSWORD;
if (!database || !username || !password || password === "CHANGE_ME") {
  throw new Error("MongoDB application credentials are missing");
}
const app = db.getSiblingDB(database);
app.createUser({
  user: username,
  pwd: password,
  roles: [{ role: "readWrite", db: database }],
});
app.createCollection("inquiries", {
  validator: {
    $jsonSchema: {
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
// TTL cleanup is asynchronous. New inquiries get an expiry based on the app setting.
app.inquiries.createIndex({ expires_at: 1 }, { expireAfterSeconds: 0 });
print("Application user and inquiries collection initialized");
