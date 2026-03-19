import React from 'react'
import ReactMarkdown from 'react-markdown'

interface Message {
  id: string
  role: 'user' | 'assistant'
  content: string
  timestamp: Date
}

interface Props {
  message: Message
  isStreaming?: boolean
  csrfToken?: string
}

/**
 * MessageBubble
 *
 * Renders a single chat message. Assistant messages support Markdown
 * (GPT-4o commonly returns formatted text). User messages are plain text.
 *
 * The `isStreaming` prop adds a blinking cursor at the end of the content
 * to indicate that more tokens are incoming.
 */
export const MessageBubble: React.FC<Props> = ({ message, isStreaming = false }) => {
  const isUser = message.role === 'user'

  return (
    <div className={`flex gap-3 ${isUser ? 'flex-row-reverse' : 'flex-row'}`}>

      {/* Avatar */}
      <div className={`
        flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center text-sm
        ${isUser
          ? 'bg-blue-600 text-white'
          : 'bg-emerald-900 border border-emerald-700 text-emerald-400'}
      `}>
        {isUser ? '👤' : '🧠'}
      </div>

      {/* Bubble */}
      <div className={`
        max-w-[78%] rounded-2xl px-4 py-3 text-sm
        ${isUser
          ? 'bg-blue-600 text-white rounded-tr-sm'
          : 'bg-gray-800 text-gray-100 rounded-tl-sm border border-gray-700'}
      `}>
        {isUser ? (
          <p className="leading-relaxed">{message.content}</p>
        ) : (
          <div className="prose prose-invert prose-sm max-w-none">
            <ReactMarkdown>{message.content}</ReactMarkdown>
            {isStreaming && (
              <span className="inline-block w-2 h-4 bg-emerald-400 ml-0.5 animate-pulse" />
            )}
          </div>
        )}

        {/* Timestamp */}
        <p className={`text-xs mt-1 ${isUser ? 'text-blue-200' : 'text-gray-500'}`}>
          {message.timestamp.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
        </p>
      </div>
    </div>
  )
}
