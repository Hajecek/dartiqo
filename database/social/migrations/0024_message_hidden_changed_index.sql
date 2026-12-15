-- Polling `changed_since`: moje smazání jen pro mě od značky po indexu (user_id, created_at).
ALTER TABLE social_message_hidden
    ADD KEY social_message_hidden_user_time_index (user_id, created_at);
