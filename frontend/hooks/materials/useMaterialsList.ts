import { useCallback, useEffect, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import {
  apiFetch,
  createLatestRequestController,
  isAbortError,
} from '@/lib/api';
import { API_URL } from '@/lib/auth';
import {
  apiEnvelopeSchema,
  materialSchema,
  readErrorPayload,
  readValidatedJson,
  typedZodSchema,
} from '@/lib/schemas';
import { z } from 'zod';
import type { Material, MaterialsResponse } from '@/components/materials/types';

export function useMaterialsList() {
  const router = useRouter();
  const requestControllerRef = useRef(createLatestRequestController());

  const [materials, setMaterials] = useState<Material[]>([]);
  const [loading, setLoading] = useState(true);
  const [hasLoadedMaterials, setHasLoadedMaterials] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');

  const [currentPage, setCurrentPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [totalMaterials, setTotalMaterials] = useState(0);

  const [error, setError] = useState('');
  const [materialsLoadError, setMaterialsLoadError] = useState('');
  const [success, setSuccess] = useState('');

  const showSuccess = (message: string) => {
    setSuccess(message);

    setTimeout(() => {
      setSuccess('');
    }, 3000);
  };

  const fetchMaterials = useCallback(
    async (page = 1) => {
      const handle = requestControllerRef.current.next();
      setLoading(true);
      setError('');

      try {
        const params = new URLSearchParams();
        params.append('page', String(page));

        if (searchQuery.trim()) {
          params.append('search', searchQuery.trim());
        }

        const response = await apiFetch(
          `${API_URL}/materials?${params.toString()}`,
          {
            method: 'GET',
            headers: {
              Accept: 'application/json',
            },
            cache: 'no-store',
            signal: handle.signal,
          }
        );

        if (!handle.isCurrent()) {
          return;
        }

        if (response.status === 401) {
          router.push('/login');
          return;
        }

        if (!response.ok) {
          const errorBody = await readErrorPayload(response);
          const errorMessage =
            typeof errorBody?.message === 'string' &&
            errorBody.message.trim() !== ''
              ? errorBody.message
              : `Gagal mengambil data materi (${response.status})`;
          throw new Error(errorMessage);
        }

        const paginationSchema = z
          .object({
            current_page: z.number().optional(),
            last_page: z.number().optional(),
            total: z.number().optional(),
          })
          .passthrough();

        const materialsPayloadSchema = apiEnvelopeSchema(
          z.array(materialSchema)
        ).extend({
          pagination: paginationSchema.optional(),
          meta: paginationSchema.optional(),
          current_page: z.number().optional(),
          last_page: z.number().optional(),
          total: z.number().optional(),
        });

        const result: MaterialsResponse = await readValidatedJson(
          response,
          typedZodSchema<MaterialsResponse>(materialsPayloadSchema),
          '/materials'
        );

        if (!handle.isCurrent()) {
          return;
        }

        setMaterials(Array.isArray(result.data) ? result.data : []);
        setMaterialsLoadError('');
        setHasLoadedMaterials(true);

        const pagination = result.pagination ?? result.meta ?? result;
        setCurrentPage(pagination.current_page || 1);
        setLastPage(pagination.last_page || 1);
        setTotalMaterials(pagination.total || 0);
      } catch (err) {
        if (isAbortError(err) || !handle.isCurrent()) {
          return;
        }

        console.warn(
          'Gagal memuat daftar materi:',
          err instanceof Error ? err.message : 'Koneksi gagal.'
        );
        setMaterialsLoadError(
          err instanceof Error
            ? err.message
            : 'Gagal mengambil data materi.'
        );
        setError(
          err instanceof Error
            ? err.message
            : 'Gagal mengambil data materi.'
        );
      } finally {
        if (handle.isCurrent()) {
          setLoading(false);
        }
      }
    },
    [router, searchQuery]
  );

  useEffect(() => {
    const controller = requestControllerRef.current;
    const timer = setTimeout(() => {
      void fetchMaterials(1);
    }, 350);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [fetchMaterials]);

  const handlePageChange = (page: number) => {
    if (page < 1 || page > lastPage || page === currentPage) {
      return;
    }

    void fetchMaterials(page);
  };

  return {
    materials,
    loading,
    hasLoadedMaterials,
    searchQuery,
    setSearchQuery,
    currentPage,
    setCurrentPage,
    lastPage,
    totalMaterials,
    error,
    setError,
    materialsLoadError,
    success,
    showSuccess,
    fetchMaterials,
    handlePageChange,
  };
}
