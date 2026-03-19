import React, { useEffect, useRef, useState } from 'react'
import { useSSEStream } from '../../hooks/useSSEStream'
import { MessageBubble } from './MessageBubble'
import { SourceCitations } from './SourceCitations'
import { FileDropzone } from '../ui/FileDropzone'

interface Message {
  id: string
  role: 'user' | 'assistant'
  content: string
  sources?: import('../../hooks/useSSEStream').Source[]
  queryLogId?: number
  timestamp: Date
}

interface ChatInterfaceProps {
  csrfToken: string
}

/**
 * ChatInterface
 *
 * Full chat UI for the DocuMind RAG system.
 *
 * State architecture:
 *   - Message history: local component state (no need to persist in Redux)
 *   - Auth / sidebar state: Redux (global UI concerns)
 *   - Server data (documents list): React Query (caching, background refresh)
 *   - SSE stream state: useSSEStream hook (isolated, self-contained)
 *
 * The streaming assistant message is rendered directly from the SSE hook's
 * `tokens` string — it updates on every token event from GPT-4o, giving
 * the appearance of live typing without React reconciliation overhead.
 */
export const ChatInterface: React.FC<ChatInterfaceProps> = ({ csrfToken }) => {
  const [messages, setMessages] = useState<Message[]>([])
  const [inputValue, setInputValue] = useState('')
  const scrollRef = useRef<HTMLDivElement>(null)
  const inputRef = useRef<HTMLInputElement>(null)

  const { status, tokens, sources, error, queryLogId, submitQuery, abort, reset } = useSSEStream()

  // Auto-scroll to bottom on new content
  useEffect(() => {
    scrollRef.current?.scrollIntoView({ behavior: 'smooth' })
  }, [tokens, messages])

  // When streaming completes, commit the assistant message to history
  useEffect(() => {
    if (status === 'done' && tokens) {
      setMessages(prev => [
        ...prev,
        {
          id: crypto.randomUUID(),
          role: 'assistant',
          content: tokens,
          sources,
          queryLogId: queryLogId ?? undefined,
          timestamp: new Date(),
        },
      ])
      reset()
    }
  }, [status, tokens, sources, queryLogId, reset])

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    const query = inputValue.trim()
    if (!query || status === 'streaming' || status === 'connecting') return

    // Add user message immediately for responsive feel
    setMessages(prev => [
      ...prev,
      {
        id: crypto.randomUUID(),
        role: 'user',
        content: query,
        timestamp: new Date(),
      },
    ])

    setInputValue('')
    await submitQuery(query, csrfToken)
    inputRef.current?.focus()
  }

  const isLoading = status === 'connecting' || status === 'streaming'

  return (
    <div className="flex h-full flex-col bg-gray-950">

      {/* Messages */}
      <div className="flex-1 overflow-y-auto px-4 py-6 space-y-6">
        {messages.length === 0 && (
          <div className="flex flex-col items-center justify-center h-full text-center space-y-4">
            <div className="text-5xl">🧠</div>
            <h2 className="text-xl font-semibold text-gray-200">DocuMind AI</h2>
            <p className="text-gray-500 max-w-md text-sm">
              Upload documents and ask natural language questions. Answers are grounded
              in your documents — no hallucination, full source citations.
            </p>
          </div>
        )}

        {messages.map(msg => (
          <div key={msg.id}>
            <MessageBubble message={msg} csrfToken={csrfToken} />
            {msg.role === 'assistant' && msg.sources && msg.sources.length > 0 && (
              <SourceCitations sources={msg.sources} />
            )}
          </div>
        ))}

        {/* Live streaming message */}
        {isLoading && (
          <div>
            <MessageBubble
              message={{
                id: 'streaming',
                role: 'assistant',
                content: tokens,
                timestamp: new Date(),
              }}
              isStreaming={status === 'streaming'}
            />
            {sources.length > 0 && <SourceCitations sources={sources} />}
          </div>
        )}

        {error && (
          <div className="rounded-lg bg-red-950 border border-red-800 px-4 py-3 text-sm text-red-300">
            ⚠ {error}
          </div>
        )}

        <div ref={scrollRef} />
      </div>

      {/* Input */}
      <div className="border-t border-gray-800 bg-gray-900 px-4 py-4">
        <form onSubmit={handleSubmit} className="flex items-center gap-3">
          <input
            ref={inputRef}
            type="text"
            value={inputValue}
            onChange={e => setInputValue(e.target.value)}
            placeholder="Ask a question about your documents..."
            disabled={isLoading}
            className="flex-1 rounded-lg border border-gray-700 bg-gray-800 px-4 py-3
                       text-gray-100 placeholder-gray-500 text-sm
                       focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500
                       disabled:opacity-50 disabled:cursor-not-allowed"
          />

          {isLoading ? (
            <button
              type="button"
              onClick={abort}
              className="rounded-lg bg-red-600 hover:bg-red-700 px-5 py-3
                         text-sm font-semibold text-white transition-colors"
            >
              Stop
            </button>
          ) : (
            <button
              type="submit"
              disabled={!inputValue.trim()}
              className="rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40
                         px-5 py-3 text-sm font-semibold text-white transition-colors
                         disabled:cursor-not-allowed"
            >
              Ask
            </button>
          )}
        </form>

        <div className="mt-2 flex items-center gap-2">
          <div className={`h-2 w-2 rounded-full ${
            status === 'streaming' ? 'bg-emerald-400 animate-pulse' :
            status === 'connecting' ? 'bg-yellow-400 animate-pulse' :
            'bg-gray-600'
          }`} />
          <span className="text-xs text-gray-500">
            {status === 'connecting' && 'Searching documents...'}
            {status === 'streaming' && 'Generating answer...'}
            {status === 'done' && 'Complete'}
            {status === 'idle' && 'Ready'}
            {status === 'error' && 'Error — please try again'}
          </span>
        </div>
      </div>
    </div>
  )
}
