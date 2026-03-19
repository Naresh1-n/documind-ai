import React, { useCallback, useState } from 'react'
import { useDocumentUpload } from '../../hooks/useDocumentUpload'

interface Props {
  onUploadComplete?: (documentId: number) => void
}

/**
 * FileDropzone
 *
 * Drag-and-drop file upload with progress tracking.
 * Accepts: PDF, DOCX, TXT, MD. Max 20MB.
 */
export const FileDropzone: React.FC<Props> = ({ onUploadComplete }) => {
  const [isDragging, setIsDragging] = useState(false)
  const { upload, progress, status, error, reset } = useDocumentUpload()

  const handleDrop = useCallback(async (e: React.DragEvent) => {
    e.preventDefault()
    setIsDragging(false)
    const file = e.dataTransfer.files[0]
    if (file) {
      const doc = await upload(file)
      if (doc) onUploadComplete?.(doc.id)
    }
  }, [upload, onUploadComplete])

  const handleFileInput = useCallback(async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]
    if (file) {
      const doc = await upload(file)
      if (doc) onUploadComplete?.(doc.id)
    }
  }, [upload, onUploadComplete])

  return (
    <div>
      <div
        onDragOver={e => { e.preventDefault(); setIsDragging(true) }}
        onDragLeave={() => setIsDragging(false)}
        onDrop={handleDrop}
        className={`
          relative rounded-xl border-2 border-dashed p-8 text-center transition-all
          ${isDragging
            ? 'border-emerald-400 bg-emerald-950'
            : 'border-gray-700 bg-gray-900 hover:border-gray-500 hover:bg-gray-850'}
          ${status === 'uploading' ? 'pointer-events-none opacity-70' : 'cursor-pointer'}
        `}
      >
        <input
          type="file"
          accept=".pdf,.docx,.txt,.md"
          onChange={handleFileInput}
          className="absolute inset-0 opacity-0 cursor-pointer"
          disabled={status === 'uploading'}
        />

        {status === 'idle' && (
          <>
            <div className="text-3xl mb-3">📄</div>
            <p className="text-gray-300 font-medium text-sm">
              Drop a document here or <span className="text-emerald-400">browse</span>
            </p>
            <p className="text-gray-600 text-xs mt-1">PDF, DOCX, TXT, MD · Max 20MB</p>
          </>
        )}

        {status === 'uploading' && (
          <div className="space-y-3">
            <div className="text-sm text-gray-300">Uploading...</div>
            <div className="w-full bg-gray-700 rounded-full h-1.5">
              <div
                className="bg-emerald-500 h-1.5 rounded-full transition-all duration-300"
                style={{ width: `${progress}%` }}
              />
            </div>
            <div className="text-xs text-gray-500">{progress}%</div>
          </div>
        )}

        {status === 'success' && (
          <div className="space-y-2">
            <div className="text-2xl">✅</div>
            <p className="text-sm text-emerald-400">Document uploaded — processing in background</p>
            <button onClick={reset} className="text-xs text-gray-500 hover:text-gray-300">
              Upload another
            </button>
          </div>
        )}
      </div>

      {error && (
        <p className="mt-2 text-xs text-red-400">⚠ {error}</p>
      )}
    </div>
  )
}
