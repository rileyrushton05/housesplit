-- HouseSplit schema, runs when the db starts with an empty volume

CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(20)  NOT NULL,  -- stored lower case
    password_hash VARCHAR(255) NOT NULL,
    nickname      VARCHAR(40)  NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- join link is /join/<join_code>
CREATE TABLE houses (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(60)  NOT NULL,
    join_code  CHAR(8)      NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_houses_join_code (join_code),
    CONSTRAINT fk_houses_creator
        FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- unique user_id = one house per person
CREATE TABLE house_members (
    house_id  INT UNSIGNED NOT NULL,
    user_id   INT UNSIGNED NOT NULL,
    joined_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (house_id, user_id),
    UNIQUE KEY uq_house_members_user (user_id),
    CONSTRAINT fk_house_members_house
        FOREIGN KEY (house_id) REFERENCES houses (id) ON DELETE CASCADE,
    CONSTRAINT fk_house_members_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- owner_id pays the provider, everyone else owes them.
-- cancelling sets is_active = 0 so the history is kept
CREATE TABLE subscriptions (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    house_id      INT UNSIGNED NOT NULL,
    owner_id      INT UNSIGNED NOT NULL,
    name          VARCHAR(60)  NOT NULL,
    cost_cents    INT UNSIGNED NOT NULL,  -- per cycle
    billing_cycle ENUM('weekly', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly',
    start_date    DATE         NOT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_subscriptions_house (house_id),
    CONSTRAINT chk_subscriptions_cost CHECK (cost_cents > 0),
    CONSTRAINT fk_subscriptions_house
        FOREIGN KEY (house_id) REFERENCES houses (id),
    CONSTRAINT fk_subscriptions_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- even split = cost / number of rows here
CREATE TABLE subscription_members (
    subscription_id INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,

    PRIMARY KEY (subscription_id, user_id),
    KEY idx_subscription_members_user (user_id),
    CONSTRAINT fk_subscription_members_subscription
        FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE,
    CONSTRAINT fk_subscription_members_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- made by the worker. cost is copied so old cycles keep the old price.
-- unique key stops two worker replicas making the same cycle
CREATE TABLE billing_cycles (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subscription_id INT UNSIGNED NOT NULL,
    period_start    DATE         NOT NULL,
    period_end      DATE         NOT NULL,
    due_date        DATE         NOT NULL,
    cost_cents      INT UNSIGNED NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_billing_cycles_period (subscription_id, period_start),
    KEY idx_billing_cycles_start (period_start),  -- trend chart
    CONSTRAINT chk_billing_cycles_dates CHECK (period_end > period_start),
    CONSTRAINT fk_billing_cycles_subscription
        FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- one row per member per cycle except the owner. the worker sets overdue
CREATE TABLE payments (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cycle_id     INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,  -- who owes
    amount_cents INT UNSIGNED NOT NULL,
    status       ENUM('unpaid', 'paid', 'overdue') NOT NULL DEFAULT 'unpaid',
    paid_at      DATETIME     NULL,
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_cycle_user (cycle_id, user_id),
    KEY idx_payments_user_status (user_id, status),  -- balances and shame board
    KEY idx_payments_status (status),                -- worker's overdue update
    -- paid_at set only when paid
    CONSTRAINT chk_payments_paid_at CHECK (
        (status = 'paid' AND paid_at IS NOT NULL)
        OR (status <> 'paid' AND paid_at IS NULL)
    ),
    CONSTRAINT fk_payments_cycle
        FOREIGN KEY (cycle_id) REFERENCES billing_cycles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_user
        FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- a row = that user used it that cycle, used for the "maybe cancel this?" flag
CREATE TABLE usage_marks (
    cycle_id  INT UNSIGNED NOT NULL,
    user_id   INT UNSIGNED NOT NULL,
    marked_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (cycle_id, user_id),
    KEY idx_usage_marks_user (user_id),
    CONSTRAINT fk_usage_marks_cycle
        FOREIGN KEY (cycle_id) REFERENCES billing_cycles (id) ON DELETE CASCADE,
    CONSTRAINT fk_usage_marks_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
