import axios from 'axios';

import type {
  StoreMaterialSettingFilters,
  StoreMaterialSettingReport,
  StoreMaterialSettingPayload,
  StoreMaterialSettingSaveResponse,
  StoreMaterialSettingDeleteResponse,
  StoreMaterialSettingBulkPayload,
  StoreMaterialSettingBulkResponse,
} from '../Types';

const API_URL = '/store/material-settings';

export type MonitoringErrors = Record<string, string[]>;

interface ApiErrorResponse {
  message?: string;
  errors?: MonitoringErrors;
}

// --------------------------------------------------
// Get monitoring settings
// --------------------------------------------------

export async function getSettings(
  storeId: number,
  filters: Partial<StoreMaterialSettingFilters> = {},
  signal?: AbortSignal
): Promise<StoreMaterialSettingReport> {
  const response = await axios.get<StoreMaterialSettingReport>(`${API_URL}/${storeId}`, {
    params: {
      search: filters.search?.trim() || undefined,

      material_id: filters.material_id ?? undefined,

      category_id: filters.category_id ?? undefined,

      is_instrument: filters.is_instrument == null ? undefined : Number(filters.is_instrument),

      monitoring_mode: filters.monitoring_mode ?? undefined,

      page: filters.page ?? 1,
      per_page: filters.per_page ?? 25,
    },

    signal,

    headers: {
      Accept: 'application/json',
    },
  });

  return response.data;
}

// --------------------------------------------------
// Save individual settings
// --------------------------------------------------

export async function saveSettings(
  payload: StoreMaterialSettingPayload
): Promise<StoreMaterialSettingSaveResponse> {
  const response = await axios.post<StoreMaterialSettingSaveResponse>(API_URL, payload, {
    headers: {
      Accept: 'application/json',
    },
  });

  return response.data;
}

// --------------------------------------------------
// Reset to automatic settings
// --------------------------------------------------

export async function resetSettings(
  storeId: number,
  materialId: number
): Promise<StoreMaterialSettingDeleteResponse> {
  const response = await axios.delete<StoreMaterialSettingDeleteResponse>(
    `${API_URL}/${storeId}/${materialId}`,
    {
      headers: {
        Accept: 'application/json',
      },
    }
  );

  return response.data;
}

// --------------------------------------------------
// Bulk monitoring update
// --------------------------------------------------

export async function bulkUpdateSettings(
  payload: StoreMaterialSettingBulkPayload
): Promise<StoreMaterialSettingBulkResponse> {
  const response = await axios.post<StoreMaterialSettingBulkResponse>(`${API_URL}/bulk`, payload, {
    headers: {
      Accept: 'application/json',
    },
  });

  return response.data;
}

// --------------------------------------------------
// Request cancellation
// --------------------------------------------------

export function isSettingsRequestCancelled(error: unknown): boolean {
  return axios.isCancel(error);
}

// --------------------------------------------------
// API error normalization
// --------------------------------------------------

export function getSettingsErrors(error: unknown): MonitoringErrors {
  if (!axios.isAxiosError<ApiErrorResponse>(error)) {
    return {
      general: ['Виникла непередбачена помилка.'],
    };
  }

  const status = error.response?.status;
  const data = error.response?.data;

  switch (status) {
    case 401:
      return {
        general: ['Необхідно повторно увійти до системи.'],
      };

    case 403:
      return {
        general: ['Недостатньо прав для виконання цієї операції.'],
      };

    case 404:
      return {
        general: ['Налаштування не знайдено. Оновіть дані.'],
      };

    case 419:
      return {
        general: ['Сесія завершилася. Оновіть сторінку.'],
      };

    case 422:
      return data?.errors && Object.keys(data.errors).length > 0
        ? data.errors
        : {
            general: [data?.message || 'Перевірте правильність введених даних.'],
          };

    case 429:
      return {
        general: ['Забагато запитів. Спробуйте трохи пізніше.'],
      };

    default:
      if (!error.response) {
        return {
          general: ['Не вдалося з’єднатися із сервером.'],
        };
      }

      return {
        general: ['Не вдалося виконати операцію. Спробуйте ще раз.'],
      };
  }
}
