-- =====================================================
-- STRIPE PAYMENT UPDATE
-- Run this once in phpMyAdmin (SQL tab) on library_management.
-- =====================================================

USE library_management;

-- 1. Store Stripe reference numbers for each penalty payment.
--    stripe_session_id     : the Checkout page created for this penalty
--    stripe_payment_intent : Stripe's ID of the actual successful payment
ALTER TABLE Penalty
    ADD COLUMN stripe_session_id VARCHAR(255) NULL DEFAULT NULL,
    ADD COLUMN stripe_payment_intent VARCHAR(255) NULL DEFAULT NULL;


-- 2. Fix returns that were saved with a NULL status.
--    Pages look for 'Pending', so NULL returns never reach Return Review.
UPDATE `Return`
SET return_status = 'Pending'
WHERE return_status IS NULL;

ALTER TABLE `Return`
    MODIFY return_status VARCHAR(30) NOT NULL DEFAULT 'Pending';
