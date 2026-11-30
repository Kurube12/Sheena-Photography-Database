# Photography Database ERD

```mermaid
erDiagram
    OWNERS {
        INT id PK
        VARCHAR(190) email UK
        VARCHAR(255) password_hash
        VARCHAR(120) display_name
        BOOLEAN is_admin
        TIMESTAMP created_at
    }

    BOOKINGS {
        BIGINT id PK
        VARCHAR(80) type
        VARCHAR(80) package
        VARCHAR(120) promo
        VARCHAR(120) date_label
        VARCHAR(80) time_label
        VARCHAR(160) name
        VARCHAR(190) email
        VARCHAR(80) phone
        TEXT notes
        ENUM status
        TIMESTAMP created_at
        TIMESTAMP updated_at
    }

    %% No FK constraints are currently defined in schema.sql
```
