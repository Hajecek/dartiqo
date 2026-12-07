-- Jednorázově po migrate_ranked_divisions.sql.
-- Výhra, když soupeř odešel před koncem prvního legu, se nezapočítá: v historii má událost `void`.

ALTER TABLE ranked_history
    MODIFY COLUMN event ENUM('promoted', 'relegated', 'shielded', 'void') NULL;
