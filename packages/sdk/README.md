# @forwext/sdk

Typed TypeScript client for calling Forwext API endpoints from browser and server applications.

Build with `npm run build --workspace @forwext/sdk`. The distributable contains the compiled `dist/` files and this README; implementation and test sources stay out of the package archive.

Import `ForwextClient` from `@forwext/sdk`, then provide the Forwext API base URL and an explicit authentication provider. Keep secret credentials on trusted server code; browser clients should use the signed-in user's supported session or a narrowly scoped public credential.
