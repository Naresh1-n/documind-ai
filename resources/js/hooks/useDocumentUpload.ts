import { useCallback, useState } from 'react'

type UploadStatus = 'idle' | 'uploading' | 'success' | 'error'

interface UploadedDocument {
  id: number
  name: string
  status: string
}

/**
 * useDocumentUpload
 *
 * Hook for uploading documents with XHR progress tracking.
 * Uses XMLHttpRequest (not fetch) to get upload progress events.
 */
export function useDocumentUpload() {
  const [progress, setProgress] = useState(0)
  const [status, setStatus]     = useState<UploadStatus>('idle')
  const [error, setError]       = useState<string | null>(null)

  const upload = useCallback(async (file: File): Promise<UploadedDocument | null> => {
    setStatus('uploading')
    setProgress(0)
    setError(null)

    return new Promise((resolve, reject) => {
      const xhr  = new XMLHttpRequest()
      const form = new FormData()
      form.append('file', file)
      form.append('name', file.name.replace(/\.[^.]+$/, ''))

      xhr.upload.addEventListener('progress', (e) => {
        if (e.lengthComputable) {
          setProgress(Math.round((e.loaded / e.total) * 100))
        }
      })

      xhr.addEventListener('load', () => {
        if (xhr.status === 201) {
          const data = JSON.parse(xhr.responseText)
          setStatus('success')
          resolve(data.data)
        } else {
          const err = JSON.parse(xhr.responseText)
          const msg = err.message ?? 'Upload failed'
          setStatus('error')
          setError(msg)
          resolve(null)
        }
      })

      xhr.addEventListener('error', () => {
        setStatus('error')
        setError('Network error — please try again')
        resolve(null)
      })

      // Get CSRF token from meta tag (Laravel Blade template)
      const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''

      xhr.open('POST', '/api/documents')
      xhr.setRequestHeader('X-CSRF-TOKEN', csrf)
      xhr.setRequestHeader('Accept', 'application/json')
      xhr.withCredentials = true
      xhr.send(form)
    })
  }, [])

  const reset = useCallback(() => {
    setStatus('idle')
    setProgress(0)
    setError(null)
  }, [])

  return { upload, progress, status, error, reset }
}
