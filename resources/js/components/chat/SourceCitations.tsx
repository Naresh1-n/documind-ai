import React, { useState } from 'react'
import type { Source } from '../../hooks/useSSEStream'

interface Props {
  sources: Source[]
}

/**
 * SourceCitations
 *
 * Displays the retrieved document chunks that grounded the AI's response.
 * Collapsible — open by default to show transparency, can be minimised.
 */
export const SourceCitations: React.FC<Props> = ({ sources }) => {
  const [expanded, setExpanded] = useState(true)

  if (!sources.length) return null

  return (
    <div className="mt-3 ml-4 border-l-2 border-gray-700 pl-4">
      <button
        onClick={() => setExpanded(v => !v)}
        className="flex items-center gap-2 text-xs text-gray-500 hover:text-gray-300 transition-colors mb-2"
      >
        <span className="text-emerald-500">◈</span>
        <span>{sources.length} source{sources.length > 1 ? 's' : ''} retrieved</span>
        <span className="text-gray-600">{expanded ? '▲' : '▼'}</span>
      </button>

      {expanded && (
        <div className="space-y-2">
          {sources.map((source, i) => (
            <div
              key={i}
              className="rounded border border-gray-800 bg-gray-900 p-3 text-xs"
            >
              <div className="flex items-center justify-between mb-1">
                <span className="font-medium text-gray-300 truncate max-w-[70%]">
                  {source.document_name}
                </span>
                <span
                  className="text-emerald-400 font-mono"
                  title="Cosine similarity score"
                >
                  {(source.similarity * 100).toFixed(0)}% match
                </span>
              </div>
              <p className="text-gray-500 leading-relaxed line-clamp-2">
                {source.excerpt}
              </p>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
