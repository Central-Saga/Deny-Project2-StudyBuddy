export function isAbortError(error: unknown): boolean {
  if (error instanceof DOMException && error.name === 'AbortError') {
    return true;
  }

  return error instanceof Error && error.name === 'AbortError';
}

export interface LatestRequestHandle {
  readonly signal: AbortSignal;
  readonly requestId: number;
  isCurrent: () => boolean;
}

export type LatestRequestResult<T> =
  | { status: 'ok'; data: T; requestId: number }
  | { status: 'stale'; requestId: number };

export interface LatestRequestController {
  next: () => LatestRequestHandle;
  run: <T>(executor: (signal: AbortSignal) => Promise<T>) => Promise<LatestRequestResult<T>>;
  abort: () => void;
  latestId: () => number;
}

/**
 * Prevents race conditions across sequential async requests by aborting any
 * previous in-flight request and ignoring stale responses that resolve late.
 */
export function createLatestRequestController(): LatestRequestController {
  let latestSequence = 0;
  let activeController: AbortController | null = null;

  const abort = () => {
    if (activeController && !activeController.signal.aborted) {
      activeController.abort();
    }
    activeController = null;
  };

  const next = (): LatestRequestHandle => {
    abort();

    const controller = new AbortController();
    activeController = controller;
    const requestId = ++latestSequence;

    return {
      signal: controller.signal,
      requestId,
      isCurrent: () => requestId === latestSequence && !controller.signal.aborted,
    };
  };

  const run = async <T>(
    executor: (signal: AbortSignal) => Promise<T>
  ): Promise<LatestRequestResult<T>> => {
    const handle = next();

    try {
      const data = await executor(handle.signal);

      if (!handle.isCurrent()) {
        return { status: 'stale', requestId: handle.requestId };
      }

      return { status: 'ok', data, requestId: handle.requestId };
    } catch (error) {
      if (isAbortError(error) || !handle.isCurrent()) {
        return { status: 'stale', requestId: handle.requestId };
      }

      throw error;
    }
  };

  return {
    next,
    run,
    abort,
    latestId: () => latestSequence,
  };
}
