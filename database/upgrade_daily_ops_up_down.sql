-- JCC.LK - Daily Operations Up / Down Ticket Income Breakdown
-- Safe, additive migration keeping `ticket_income = ticket_income_up + ticket_income_down`.

ALTER TABLE daily_operations
    ADD COLUMN IF NOT EXISTS ticket_income_up DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER trip_number,
    ADD COLUMN IF NOT EXISTS ticket_income_down DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER ticket_income_up;
