'use client';

import { Component, type ErrorInfo, type ReactNode } from 'react';
import { logBoundaryError } from '@/lib/observability/error-logger';
import ErrorFallbackView from './ErrorFallbackView';

interface ErrorBoundaryProps {
  boundaryName: string;
  children: ReactNode;
  fallback?: ReactNode;
  homeHref?: string;
  homeLabel?: string;
  compact?: boolean;
}

interface ErrorBoundaryState {
  hasError: boolean;
}

export default class ErrorBoundary extends Component<
  ErrorBoundaryProps,
  ErrorBoundaryState
> {
  public state: ErrorBoundaryState = { hasError: false };

  public static getDerivedStateFromError(): ErrorBoundaryState {
    return { hasError: true };
  }

  public componentDidCatch(error: Error, info: ErrorInfo): void {
    logBoundaryError(
      this.props.boundaryName,
      error,
      info.componentStack ? 'client-boundary' : null
    );
  }

  private readonly handleReset = (): void => {
    this.setState({ hasError: false });
  };

  public render(): ReactNode {
    if (this.state.hasError) {
      if (this.props.fallback) {
        return this.props.fallback;
      }

      return (
        <ErrorFallbackView
          title="Bagian halaman gagal dimuat"
          description="Terjadi kendala saat menampilkan konten ini. Klik Coba Lagi untuk memulihkan tampilan."
          onReset={this.handleReset}
          homeHref={this.props.homeHref ?? '/dashboard'}
          homeLabel={this.props.homeLabel ?? 'Kembali ke Dashboard'}
          compact={this.props.compact ?? true}
        />
      );
    }

    return this.props.children;
  }
}
