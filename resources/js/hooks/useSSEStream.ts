import { useCallback, useEffect, useRef, useState } from 'react'

export type SSEStatus = 'idle' | 'connecting' | 'streaming' | 'done' | 'error'

export interface Source {
  document_name: string
  chunk_index: number
  similarity: number
  excerpt: string
}

export interface SSEStreamState {
  status: SSEStatus
  tokens: string          // accumulated full response
  sources: Source[]       // retrieved document chunks
  error: string | null
  queryLogId: number | null
}

/**
 * useSSEStream
 *
 * Custom hook that manages the full lifecycle of a Server-Sent Events
 * connection to the Laravel RAG streaming endpoint.
 *
 * Why SSE over WebSocket:
 *   - LLM output is strictly unidirectional (server → client)
 *   - SSE is HTTP/1.1 compatible — no upgrade handshake
 *   - Automatic reconnection built into the EventSource API
 *   - No separate WebSocket server or nginx upgrade config required
 *
 * Why POST-then-EventSource pattern:
 *   EventSource only supports GET. We POST the query first to get a
 *   short-lived stream token, then open EventSource with that token.
 *   This keeps auth headers and CSRF protection intact.
 */
export function useSSEStream() {
  const [state, setState] = useState<SSEStreamState>({
    status: 'idle',
    tokens: '',
    sources: [],
    error: null,
    queryLogId: null,
  })

  const eventSourceRef = useRef<EventSource | null>(null)
  const abortRef = useRef<AbortController | null>(null)

  const reset = useCallback(() => {
    setState({ status: 'idle', tokens: '', sources: [], error: null, queryLogId: null })
  }, [])

  const abort = useCallback(() => {
    eventSourceRef.current?.close()
    abortRef.current?.abort()
    setState(prev => ({ ...prev, status: 'idle' }))
  }, [])

  /**
   * Submit a query and open the SSE stream.
   *
   * Flow:
   *   1. POST /api/query/init → receive a one-time stream_token
   *   2. Open EventSource at /api/query/stream?token={stream_token}
   *   3. Handle: 'sources' event → populate source citations
   *   4. Handle: 'token' event  → append to displayed text
   *   5. Handle: 'done' event   → close connection, store queryLogId
   *   6. Handle: 'error' event  → surface error message
   */
  const submitQuery = useCallback(async (query: string, csrfToken: string) => {
    // Clean up any previous stream
    eventSourceRef.current?.close()
    abortRef.current?.abort()

    setState({ status: 'connecting', tokens: '', sources: [], error: null, queryLogId: null })

    try {
      // Step 1: Get a short-lived stream token
      abortRef.current = new AbortController()
      const initResponse = await fetch('/api/query/init', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json',
        },
        body: JSON.stringify({ query }),
        signal: abortRef.current.signal,
        credentials: 'include',
      })

      if (!initResponse.ok) {
        const err = await initResponse.json()
        throw new Error(err.message ?? 'Failed to initialize stream')
      }

      const { stream_token } = await initResponse.json()

      // Step 2: Open EventSource with stream token
      const url = `/api/query/stream?token=${encodeURIComponent(stream_token)}`
      const es = new EventSource(url, { withCredentials: true })
      eventSourceRef.current = es

      setState(prev => ({ ...prev, status: 'streaming' }))

      // Step 3: Sources — populate citations before answer starts
      es.addEventListener('sources', (e: MessageEvent) => {
        try {
          const sources: Source[] = JSON.parse(e.data)
          setState(prev => ({ ...prev, sources }))
        } catch {
          // ignore malformed source data
        }
      })

      // Step 4: Token — append each GPT-4o token as it arrives
      es.addEventListener('token', (e: MessageEvent) => {
        try {
          const { text } = JSON.parse(e.data)
          setState(prev => ({ ...prev, tokens: prev.tokens + text }))
        } catch {
          // ignore malformed token
        }
      })

      // Step 5: Done
      es.addEventListener('done', (e: MessageEvent) => {
        try {
          const { query_log_id } = JSON.parse(e.data)
          setState(prev => ({ ...prev, status: 'done', queryLogId: query_log_id }))
        } catch {
          setState(prev => ({ ...prev, status: 'done' }))
        }
        es.close()
      })

      // Step 6: Error event from server
      es.addEventListener('error', (e: MessageEvent) => {
        try {
          const { message } = JSON.parse(e.data)
          setState(prev => ({ ...prev, status: 'error', error: message }))
        } catch {
          setState(prev => ({ ...prev, status: 'error', error: 'Stream error occurred' }))
        }
        es.close()
      })

      // Network-level EventSource error
      es.onerror = () => {
        if (es.readyState === EventSource.CLOSED) return
        setState(prev => ({ ...prev, status: 'error', error: 'Connection lost. Please try again.' }))
        es.close()
      }

    } catch (err: unknown) {
      if (err instanceof Error && err.name === 'AbortError') return
      setState(prev => ({
        ...prev,
        status: 'error',
        error: err instanceof Error ? err.message : 'An unexpected error occurred',
      }))
    }
  }, [])

  // Cleanup on unmount
  useEffect(() => {
    return () => {
      eventSourceRef.current?.close()
      abortRef.current?.abort()
    }
  }, [])

  return { ...state, submitQuery, abort, reset }
}
