"""Non-overwriting on-host safety copy before v2. No user rows cross the connection.

Each table is checked separately. This does not promise a global point-in-time dump.
The two existing trigger definitions are preserved as metadata, not active triggers.
"""
import argparse
import re
import sys
from pathlib import Path

import pymysql

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from tri91_secrets import production_db_config


def ident(value):
    if not re.fullmatch(r'[a-zA-Z0-9_]+',value):
        raise ValueError('Unsupported identifier')
    return '`'+value+'`'


def run(db, target):
    if not re.fullmatch('tri91snap[0-9]{12}',target):
        sys.exit('Expected tri91snapYYYYMMDDHHMM')
    dst=ident(target)
    with db.cursor() as c:
        c.execute('SELECT DATABASE(),VERSION()')
        schema,version=c.fetchone()
        if schema!='tripitaka91_dbnew' or not version.startswith('10.6.20-MariaDB'):
            sys.exit('Unexpected source server or schema')
        c.execute("""SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() ORDER BY DATA_LENGTH DESC""")
        tables=c.fetchall()
        if len(tables)!=29 or any(e not in ('InnoDB','MyISAM') for t,e in tables):
            sys.exit('Original 29 base tables required')
        c.execute('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')
        if {r[0] for r in c}!={'log_edit_history_queue_audio','log_speak_audit_application'}:
            sys.exit('Unexpected trigger set')
        c.execute("SET SESSION lock_wait_timeout=5,innodb_lock_wait_timeout=5")
        c.execute("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED")
        c.execute("SET SESSION sql_mode=CONCAT_WS(',',@@sql_mode,'NO_AUTO_VALUE_ON_ZERO')")
        c.execute(f'CREATE DATABASE {dst} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci')
        c.execute(f"""CREATE TABLE {dst}.snapshot_triggers AS
            SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_TIMING,ACTION_STATEMENT,SQL_MODE,
                   CHARACTER_SET_CLIENT,COLLATION_CONNECTION,DATABASE_COLLATION
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()""")
        c.execute(f"""CREATE TABLE {dst}.snapshot_checks (
            table_name VARCHAR(64) PRIMARY KEY, copied_rows BIGINT, checksum_value BIGINT UNSIGNED,
            verified_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB""")
        for name,engine in tables:
            src=ident(schema)+'.'+ident(name)
            copy=dst+'.'+ident(name)
            c.execute(f'CREATE TABLE {copy} LIKE {src}')
            c.execute(f'INSERT INTO {copy} SELECT * FROM {src}')
            count=c.rowcount
            c.execute(f'CHECKSUM TABLE {src}, {copy} EXTENDED')
            checks=[r[1] for r in c]
            c.execute(f'SELECT COUNT(*) FROM {copy}')
            if len(checks)!=2 or checks[0] is None or checks[0]!=checks[1] or c.fetchone()[0]!=count:
                sys.exit('Verify failed, do not migrate: '+name)
            c.execute(f'INSERT INTO {dst}.snapshot_checks(table_name,copied_rows,checksum_value) VALUES(%s,%s,%s)',
                      [name,count,checks[0]])
            print('verified',name,flush=True)
        c.execute(f'SELECT COUNT(*) FROM {dst}.snapshot_triggers')
        if c.fetchone()[0]!=2:
            sys.exit('Incomplete trigger metadata')
        print('Verified 29 tables and two trigger definitions:',target)


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--create-snapshot',required=True)
    args=parser.parse_args()
    try:
        with pymysql.connect(**production_db_config(),charset='utf8mb4',autocommit=True,
                             connect_timeout=10,read_timeout=600) as db:
            run(db,args.create_snapshot)
    except pymysql.MySQLError as e:
        sys.exit('Snapshot failed, source left untouched. DB error '+str(e.args[0]))
