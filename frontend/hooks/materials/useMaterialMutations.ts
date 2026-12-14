import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { apiFetch, parseApiError, type FieldErrors } from '@/lib/api';
import {
  apiMessageResponseSchema,
  readErrorPayload,
  readOptionalValidatedJson,
  readValidatedJson,
} from '@/lib/schemas';
import { API_URL } from '@/lib/auth';
import type { Material } from '@/components/materials/types';

interface UseMaterialMutationsParams {
  materials: Material[];
  currentPage: number;
  fetchMaterials: (page?: number) => Promise<void>;
  setError: (message: string) => void;
  showSuccess: (message: string) => void;
}

export function useMaterialMutations({
  materials,
  currentPage,
  fetchMaterials,
  setError,
  showSuccess,
}: UseMaterialMutationsParams) {
  const router = useRouter();

  const [uploading, setUploading] = useState(false);
  const [formError, setFormError] = useState('');
  const [formFieldErrors, setFormFieldErrors] = useState<FieldErrors>({});
  const [downloadingId, setDownloadingId] = useState<number | null>(null);
  const [deletingId, setDeletingId] = useState<number | null>(null);
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editingMaterial, setEditingMaterial] = useState<Material | null>(null);
  const [materialToDelete, setMaterialToDelete] = useState<Material | null>(null);

  const [formData, setFormData] = useState<{
    title: string;
    subject: string;
    description: string;
    file: File | null;
  }>({
    title: '',
    subject: '',
    description: '',
    file: null,
  });

  const resetForm = () => {
    setFormData({
      title: '',
      subject: '',
      description: '',
      file: null,
    });
    setFormError('');
    setFormFieldErrors({});
  };

  const openCreateModal = () => {
    setEditingMaterial(null);
    resetForm();
    setIsModalOpen(true);
  };

  const openEditModal = (material: Material) => {
    if (!material.is_owner) return;

    setEditingMaterial(material);
    setFormData({
      title: material.title,
      subject: material.subject,
      description: material.description || '',
      file: null,
    });
    setIsModalOpen(true);
  };

  const closeMaterialModal = () => {
    if (uploading) return;

    setIsModalOpen(false);
    setEditingMaterial(null);
    resetForm();
  };

  const handleInputChange = (
    event: React.ChangeEvent<
      HTMLInputElement | HTMLTextAreaElement
    >
  ) => {
    const { name, value } = event.target;

    setFormData((previous) => ({
      ...previous,
      [name]: value,
    }));
    setFormFieldErrors((prev) => {
      if (!prev[name]) return prev;
      const next = { ...prev };
      delete next[name];
      return next;
    });
  };

  const handleFileChange = (
    event: React.ChangeEvent<HTMLInputElement>
  ) => {
    const selectedFile = event.target.files?.[0];

    if (!selectedFile) {
      return;
    }

    // Sama dengan validasi backend: maksimal 10 MB
    if (selectedFile.size > 10 * 1024 * 1024) {
      setFormFieldErrors((prev) => ({
        ...prev,
        file: 'Ukuran file maksimal 10 MB.',
      }));
      setFormError('Ukuran file maksimal 10 MB.');
      event.target.value = '';
      return;
    }

    setFormData((previous) => ({
      ...previous,
      file: selectedFile,
    }));
    setFormFieldErrors((prev) => {
      if (!prev.file) return prev;
      const next = { ...prev };
      delete next.file;
      return next;
    });
  };

  const handleSubmit = async (
    event: React.FormEvent<HTMLFormElement>
  ) => {
    event.preventDefault();
    if (uploading) {
      return;
    }

    if (!formData.title.trim()) {
      setFormFieldErrors({ title: 'Judul materi wajib diisi.' });
      setFormError('Judul materi wajib diisi.');
      return;
    }

    if (!formData.subject.trim()) {
      setFormFieldErrors({ subject: 'Mata kuliah wajib diisi.' });
      setFormError('Mata kuliah wajib diisi.');
      return;
    }

    if (!editingMaterial && !formData.file) {
      setFormFieldErrors({ file: 'Silakan pilih file materi terlebih dahulu.' });
      setFormError('Silakan pilih file materi terlebih dahulu.');
      return;
    }

    const token = "cookie";

    if (!token) {
      router.push('/login');
      return;
    }

    setUploading(true);
    setFormError('');
    setFormFieldErrors({});
    setError('');

    try {
      const uploadData = new FormData();

      uploadData.append('title', formData.title.trim());
      uploadData.append('subject', formData.subject.trim());
      uploadData.append(
        'description',
        formData.description.trim()
      );
      if (formData.file) {
        uploadData.append('file', formData.file);
      }

      const requestUrl = editingMaterial
        ? `${API_URL}/materials/${editingMaterial.id}`
        : `${API_URL}/materials`;

      if (editingMaterial) {
        // Laravel method spoofing menjaga upload file tetap kompatibel
        // saat endpoint update menggunakan PATCH.
        uploadData.append('_method', 'PATCH');
      }

      const response = await apiFetch(requestUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
        },
        body: uploadData,
      });

      if (response.status === 401) {
        router.push('/login');
        return;
      }

      const result = await readValidatedJson(
        response,
        apiMessageResponseSchema,
        '/materials'
      );

      if (!response.ok) {
        const parsed = parseApiError(
          result,
          result.message || 'Gagal mengunggah materi.',
          response.status
        );
        setFormFieldErrors(parsed.fieldErrors);
        setFormError(parsed.message);
        return;
      }

      const successMessage = editingMaterial
        ? 'Materi berhasil diperbarui.'
        : 'Materi berhasil diunggah.';

      resetForm();
      setEditingMaterial(null);
      setIsModalOpen(false);

      showSuccess(successMessage);

      await fetchMaterials(editingMaterial ? currentPage : 1);
    } catch (err) {
      console.error('Gagal upload materi:', err);

      setFormError(
        err instanceof Error
          ? err.message
          : 'Gagal mengunggah materi.'
      );
    } finally {
      setUploading(false);
    }
  };

  const handleDownload = async (material: Material) => {
    const token = "cookie";

    if (!token) {
      router.push('/login');
      return;
    }

    setDownloadingId(material.id);

    try {
      const response = await apiFetch(
        `${API_URL}/materials/${material.id}/download`,
        {
          method: 'GET',
          headers: {
            Accept: '*/*',
          },
        }
      );

      if (response.status === 401) {
        router.push('/login');
        return;
      }

      if (!response.ok) {
        let message = 'Gagal mengunduh materi.';

        try {
          const result = await readErrorPayload(response);

          if (result?.message) {
            message = result.message;
          }
        } catch {
          // Response bukan JSON
        }

        throw new Error(message);
      }

      const blob = await response.blob();
      const objectUrl = URL.createObjectURL(blob);

      const extension =
        material.file_type?.toLowerCase() || 'file';

      const fileName = `${material.title}.${extension}`;

      const link = document.createElement('a');

      link.href = objectUrl;
      link.download = fileName;

      document.body.appendChild(link);
      link.click();
      link.remove();

      URL.revokeObjectURL(objectUrl);

      showSuccess(`Mengunduh ${fileName}...`);
    } catch (err) {
      console.error('Gagal download:', err);

      alert(
        err instanceof Error
          ? err.message
          : 'Gagal mengunduh file.'
      );
    } finally {
      setDownloadingId(null);
    }
  };

  const handleDelete = async (material: Material) => {
    if (!material.is_owner) return;

    const token = "cookie";

    if (!token) {
      router.push('/login');
      return;
    }

    setDeletingId(material.id);
    setError('');

    try {
      const response = await apiFetch(
        `${API_URL}/materials/${material.id}`,
        {
          method: 'DELETE',
          headers: {
            Accept: 'application/json',
          },
        }
      );

      if (response.status === 401) {
        router.push('/login');
        return;
      }

      const result = await readOptionalValidatedJson(
        response,
        apiMessageResponseSchema,
        {},
        '/materials'
      );

      if (!response.ok) {
        throw new Error(
          result.message || 'Gagal menghapus materi.'
        );
      }

      showSuccess(
        result.message || 'Materi berhasil dihapus.'
      );

      setMaterialToDelete(null);

      const targetPage =
        materials.length === 1 && currentPage > 1
          ? currentPage - 1
          : currentPage;

      await fetchMaterials(targetPage);
    } catch (err) {
      console.error('Gagal menghapus materi:', err);

      alert(
        err instanceof Error
          ? err.message
          : 'Gagal menghapus materi.'
      );
    } finally {
      setDeletingId(null);
    }
  };

  return {
    uploading,
    formError,
    formFieldErrors,
    setFormFieldErrors,
    downloadingId,
    deletingId,
    isModalOpen,
    editingMaterial,
    materialToDelete,
    setMaterialToDelete,
    formData,
    openCreateModal,
    openEditModal,
    closeMaterialModal,
    handleInputChange,
    handleFileChange,
    handleSubmit,
    handleDownload,
    handleDelete,
  };
}
