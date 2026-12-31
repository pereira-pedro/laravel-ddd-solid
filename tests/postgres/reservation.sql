-- One stock position per account. A hold always covers whole units.
CREATE TABLE stock (
    account_id integer PRIMARY KEY,
    on_hand integer NOT NULL,
    held integer NOT NULL DEFAULT 0 CHECK (held BETWEEN 0 AND on_hand),
    available integer GENERATED ALWAYS AS (on_hand - held) STORED
);

CREATE TABLE order_lines (
    account_id integer NOT NULL,
    line_id integer NOT NULL,
    buyer_id integer NOT NULL,
    PRIMARY KEY (account_id, line_id)
);

CREATE TABLE holds (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    account_id integer NOT NULL REFERENCES stock,
    request_id integer NOT NULL,
    buyer_id integer NOT NULL,
    line_id integer NOT NULL,
    units integer NOT NULL CHECK (units > 0),
    state text NOT NULL DEFAULT 'active' CHECK (state IN ('active', 'released', 'collected')),
    UNIQUE (account_id, request_id),
    FOREIGN KEY (account_id, line_id) REFERENCES order_lines
);

CREATE TABLE outbox (
    hold_id bigint PRIMARY KEY REFERENCES holds
);

-- A buyer must own the original request and still have access to its line.
CREATE FUNCTION lock_owned_hold(account integer, buyer integer, request integer)
RETURNS holds LANGUAGE sql STRICT AS $$
    SELECT h.* FROM holds AS h
        JOIN order_lines AS original USING (account_id, line_id)
        WHERE h.account_id = account AND h.request_id = request
          AND h.buyer_id = buyer AND original.buyer_id = buyer
        FOR UPDATE OF h FOR SHARE OF original;
$$;

-- The server verifies the account, buyer and request binding. Line and units are typed
-- business inputs. The uncommitted hold is also the claim on the request ID.
CREATE FUNCTION reserve(account integer, buyer integer, request integer, line integer, quantity integer)
RETURNS text LANGUAGE plpgsql STRICT AS $$
DECLARE
    hold holds%ROWTYPE;
BEGIN
    IF quantity < 1 OR request < 1 THEN
        RETURN 'invalid';
    END IF;

    PERFORM 1 FROM order_lines
        WHERE account_id = account AND line_id = line AND buyer_id = buyer
        FOR SHARE;
    IF NOT FOUND THEN
        RETURN 'denied';
    END IF;

    INSERT INTO holds (account_id, request_id, buyer_id, line_id, units)
        VALUES (account, request, buyer, line, quantity)
        ON CONFLICT (account_id, request_id) DO NOTHING
        RETURNING * INTO hold;

    IF NOT FOUND THEN
        -- At READ COMMITTED this statement sees the committed winner. Lock and
        -- authorize its original line even if the replay names another line.
        hold := lock_owned_hold(account, buyer, request);
        IF hold.id IS NULL THEN
            RETURN 'denied';
        END IF;
        IF hold.line_id <> line OR hold.units <> quantity THEN
            RETURN 'conflict';
        END IF;
    ELSE
        UPDATE stock SET held = held + quantity
            WHERE account_id = account AND available >= quantity;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Unavailable' USING ERRCODE = 'P1001';
        END IF;
        INSERT INTO outbox (hold_id) VALUES (hold.id);
    END IF;

    RETURN 'hold-' || hold.id;
END;
$$;

-- Only the original buyer with current access can finish a hold. The competing
-- operation must decide from the state it sees after acquiring the hold lock.
CREATE FUNCTION finish_hold(account integer, buyer integer, request integer, terminal text)
RETURNS text LANGUAGE plpgsql STRICT AS $$
DECLARE
    hold holds%ROWTYPE;
BEGIN
    IF terminal NOT IN ('released', 'collected') THEN
        RETURN 'invalid';
    END IF;

    hold := lock_owned_hold(account, buyer, request);
    IF hold.id IS NULL THEN
        RETURN 'denied';
    END IF;
    IF hold.state <> 'active' THEN
        RETURN CASE WHEN hold.state = terminal THEN 'replay' ELSE 'refused' END;
    END IF;

    UPDATE stock SET held = held - hold.units,
        on_hand = on_hand - CASE WHEN terminal = 'collected' THEN hold.units ELSE 0 END
        WHERE account_id = account;
    UPDATE holds SET state = terminal WHERE account_id = account AND id = hold.id;
    RETURN terminal;
END;
$$;
