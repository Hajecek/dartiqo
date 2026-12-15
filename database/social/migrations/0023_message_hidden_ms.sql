-- Smazání jen pro mě se posílá i na další zařízení hráče (changed_since): čas s ms jako social_messages.updated_at.
ALTER TABLE social_message_hidden
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
