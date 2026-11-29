# Contributing

This is a historical project. Keep changes small enough to review against its existing schema and behavior.

1. Use a branch and synthetic local data. Do not commit credentials, reset links, user uploads or database exports.
2. Explain the problem, the expected behavior and any database or configuration change.
3. Add a regression for a behavioral fix and run the checks documented in the README.
4. Keep external payment and email calls out of automated tests.
5. Submit a pull request with the test result and any remaining limitation. Repository changes do not authorize a live deployment.

Security-related changes should preserve verified existing accounts where possible, reject invalid requests before mutation, and avoid disclosing SQL errors to users. A focused fix should not be described as a complete security audit.
