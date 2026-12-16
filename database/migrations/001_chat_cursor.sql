-- Apply once to instances created before cursor-based chat history.
ALTER TABLE chat_messages ADD INDEX idx_chat_messages_cursor (chat_id, id);
