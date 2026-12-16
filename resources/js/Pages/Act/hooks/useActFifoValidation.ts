import { useEffect, useMemo, useState } from 'react';
import axios from 'axios';
import type { ActRow, ActPreviewResult } from '../types';
import { buildActPreviewPayload } from '../functions/actPayload';

type PreviewState = {
  key: string;
  result: ActPreviewResult | null;
  error: string | null;
  pending: boolean;
};

export function useActFifoValidation(
  actDate: string,
  rows: readonly ActRow[],
  enabled = true,
) {
  const request = useMemo(() => {
    if (!enabled || !rows.some(row => row.pricing_id !== null)) {
      return { key: '', error: null };
    }
    try {
      return { key: JSON.stringify(buildActPreviewPayload(actDate, rows)), error: null };
    } catch (error) {
      return { key: '', error: error instanceof Error ? error.message : 'Некоректні дані акта.' };
    }
  }, [actDate, rows, enabled]);

  const [state, setState] = useState<PreviewState>({
    key: '', result: null, error: null, pending: false,
  });
  const key = request.key;

  useEffect(() => {
    if (!key) {
      setState({ key: '', result: null, error: null, pending: false });
      return;
    }
    const controller = new AbortController();
    let active = true;
    setState({ key, result: null, error: null, pending: true });
    const timer = setTimeout(async () => {
      try {
        const response = await axios.post<ActPreviewResult>(
          '/act/fifo-preview', JSON.parse(key), { signal: controller.signal },
        );
        if (active) setState({ key, result: response.data, error: null, pending: false });
      } catch (error) {
        if (!active || controller.signal.aborted) return;
        const message = axios.isAxiosError(error)
          ? error.response?.data?.message : null;
        setState({ key, result: null, error: typeof message === 'string' ? message : 'Не вдалося розрахувати акт.', pending: false });
      }
    }, 300);
    return () => {
      active = false;
      clearTimeout(timer);
      controller.abort();
    };
  }, [key]);

  const current = Boolean(key) && state.key === key;
  const result = current ? state.result : null;
  const pending = Boolean(key) && (!current || state.pending);
  return {
    result,
    pending,
    error: request.error ?? (current ? state.error : null),
    canPost: !pending && result?.can_post === true,
    hasShortage: result?.has_shortage ?? false,
  };
}

export default useActFifoValidation;
