create table if not exists b_br_business_ai_helper_prompt
(
    ID              int(18)      not null auto_increment,
    TITLE           varchar(255) NULL,
    DESCRIPTION     TEXT         NULL,
    MODEL_ID        int(18)      NULL,
    SETTINGS        TEXT         NULL,
    ADD_SETTINGS    TEXT         NULL,
    RESULT_SETTINGS TEXT         NULL,
    PRIMARY KEY (ID)
);