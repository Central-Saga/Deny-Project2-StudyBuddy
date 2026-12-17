import { afterAll, afterEach, beforeAll } from 'vitest';
import { server } from './server';

export function setupMswServer(): void {
  beforeAll(() => {
    server.listen({ onUnhandledRequest: 'error' });
  });

  afterEach(() => {
    server.resetHandlers();
  });

  afterAll(() => {
    server.close();
  });
}
