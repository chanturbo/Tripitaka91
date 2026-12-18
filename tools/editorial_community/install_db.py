"""One-time deployment of the reviewed v2 schema. No PHP or host changes."""
import argparse
from pathlib import Path
import re
import sys

import pymysql
from preflight import check, production_db_config, TABLES

HERE = Path(__file__).resolve().parent


def statements(filename):
    delimiter = ';'
    lines = []
    for line in (HERE / filename).read_text(encoding='utf8').splitlines():
        if not line.strip() or line.startswith('--'):
            continue
        if line.startswith('DELIMITER '):
            if lines:
                raise ValueError('partial SQL')
            delimiter = line.split()[1]
            continue
        lines.append(line)
        if line.endswith(delimiter):
            yield '\n'.join(lines)[:-len(delimiter)]
            lines = []
    if lines:
        raise ValueError('unfinished SQL')


def plan():
    # Install capture before backfill. Do not issue DDL during the seed transaction.
    schema, triggers, inserts, ready = [], [], [], []
    for sql in statements('migration.sql'):
        if sql.startswith('CREATE PROCEDURE tri91_seed_review()'):
            seed = sql.split(' START TRANSACTION;\n')[1].split('\n COMMIT;')[0]
            inserts = [s.strip() for s in seed.split(';') if s.strip()]
        elif sql in ('CALL tri91_seed_review()', 'DROP PROCEDURE tri91_seed_review'):
            continue
        elif sql.startswith('CREATE TRIGGER IF NOT EXISTS tri91_review_'):
            triggers.append(sql.replace('IF NOT EXISTS ', '', 1))
        elif sql.startswith('UPDATE review_settings SET ready=1'):
            ready.append(sql)
        elif sql.startswith(('SET NAMES','SET SESSION','BEGIN NOT ATOMIC','CREATE TABLE IF NOT EXISTS review_','INSERT IGNORE INTO review_settings')):
            schema.append(sql.replace('IF NOT EXISTS review_', 'review_', 1))
        else:
            raise ValueError('Unexpected SQL')
    if len(triggers)!=9 or len(inserts)!=2 or len(ready)!=1 or not all(s.startswith('INSERT INTO review_event(') for s in inserts):
        raise ValueError('Migration file changed')
    return schema+triggers, inserts, ready[0]


def install(db, backup):
    if not re.fullmatch('tri91snap[0-9]{12}',backup):
        sys.exit('Snapshot name required')
    ddl, inserts, ready = plan()
    with db.cursor() as c:
        c.execute('SELECT DATABASE(),VERSION()')
        name,version=c.fetchone()
        if name!='tripitaka91_dbnew' or not version.startswith('10.6.20-MariaDB'):
            sys.exit('Wrong server')
        c.execute("SELECT GET_LOCK('tri91_review_v2_install',0)")
        if c.fetchone()[0]!=1:
            sys.exit('Installer already running')
        check(c)
        c.execute(f'SELECT table_name,checksum_value FROM {backup}.snapshot_checks')
        checks=dict(c.fetchall())
        c.execute('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')
        if len(checks)!=29 or set(checks)!={r[0] for r in c}:
            sys.exit('Incomplete backup')
        c.execute(f'SELECT COUNT(*) FROM {backup}.snapshot_triggers')
        if c.fetchone()[0]!=2:
            sys.exit('Missing trigger metadata')
        for table in TABLES:
            c.execute(f'CHECKSUM TABLE {table}, {backup}.{table} EXTENDED')
            if [r[1] for r in c]!=[checks[table],checks[table]]:
                sys.exit('Source changed since backup: '+table)
        print('Source matched snapshot',flush=True)
        c.execute('SET SESSION innodb_lock_wait_timeout=5')
        c.execute('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')
        for sql in ddl:
            c.execute(sql)
        print('Installed schema; feature disabled',flush=True)
        db.begin()
        try:
            # Share locks protect seed inputs until capture and seed are reconciled.
            counts={}
            for table in TABLES:
                c.execute(f'SELECT COUNT(*) FROM {table} LOCK IN SHARE MODE')
                counts[table]=c.fetchone()[0]
            c.execute('SELECT COUNT(*) FROM review_event FOR UPDATE')
            if c.fetchone()[0]:
                raise RuntimeError('Concurrent activity detected; reconcile before opening')
            for sql in inserts:
                c.execute(sql)
            c.execute('SELECT COUNT(*) FROM log_edit_history WHERE reverted_at IS NOT NULL')
            expected=sum(counts.values())+c.fetchone()[0]
            c.execute('SELECT COUNT(*) FROM log_edit_dispute WHERE resolved_at IS NOT NULL')
            expected+=c.fetchone()[0]
            c.execute('SELECT COUNT(*) FROM review_event')
            if c.fetchone()[0]!=expected:
                raise RuntimeError('Wrong event count')
            for sql in statements('verify.sql'):
                if sql.startswith('SELECT COUNT(*) AS'):
                    c.execute(sql)
                    if c.fetchone()[0]!=0:
                        raise RuntimeError('Verification failed')
            c.execute(ready)
            c.execute('SELECT schema_version,ready,enabled FROM review_settings WHERE id=1')
            if c.fetchone()!=(2,1,0):
                raise RuntimeError('Unexpected feature state')
            db.commit()
            print('Committed events:',expected,'enabled=0')
        except BaseException:
            db.rollback()
            raise


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--snapshot',required=True)
    args=parser.parse_args()
    try:
        with pymysql.connect(**production_db_config(),charset='utf8mb4',autocommit=True,
                             connect_timeout=10,read_timeout=180) as db:
            install(db,args.snapshot)
    except pymysql.MySQLError as exc:
        sys.exit('Inspect schema before retry. Database error '+str(exc.args[0]))
