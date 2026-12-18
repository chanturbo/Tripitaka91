"""Read-only production checks. Optional anonymised projection goes only to an isolated test container."""
import argparse
import re
import subprocess
import sys
from pathlib import Path

import pymysql

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from tri91_secrets import production_db_config

POS = 'tripitaka91_book tripitaka91_page tripitaka91_page_sub tripitaka91_line'
TABLES = {
    'log_edit': POS+' tripitaka91_user tripitaka91_wordincorrect tripitaka91_wordcorrect tripitaka91_dateadd book_detail_new',
    'log_edit_confirm': POS+' tripitaka91_user tripitaka91_dateconfirm',
    'log_edit_history': POS+' id applied_by applied_at reverted_by reverted_at book_detail_before book_detail_after source',
    'log_edit_dispute': POS+' id tripitaka91_user tripitaka91_dateadd resolved_at resolved_by status history_id',
}
REQUIRED = {**TABLES, 'tripitaka91_91book_line':'book_id book_pages book_pages_sub book_lines book_detail',
            'users':'username active level_access', 'user_activity_log':'user_email activity','log_edit_audio_review':'history_id'}
TARGET = 'tri91-review-v2'


def check(cur):
    problems = []
    cur.execute('SELECT VERSION(),@@character_set_database,@@time_zone')
    version,charset,zone = cur.fetchone()
    print('Server:',version,charset,zone)
    # Never print grants, account names, hosts, password hashes or connection settings.
    cur.execute('SHOW GRANTS')
    permissions=set()
    for grant, in cur:
        match=re.match(r'^GRANT (.+?) ON (.+?) TO ',grant)
        if match and match[2].replace(chr(96),'') in ('*.*',cur.connection.db.decode()+'.*'):
            permissions.update(match[1].split(', '))
    needed={'SELECT','INSERT','UPDATE','DELETE','CREATE','CREATE ROUTINE','ALTER ROUTINE','EXECUTE','TRIGGER'}
    missing=[] if 'ALL PRIVILEGES' in permissions else sorted(needed-permissions)
    print('Direct grant visibility (role grants may differ):',missing or 'no obvious gaps')
    cur.execute('SELECT @@max_allowed_packet,@@log_bin,@@log_bin_trust_function_creators')
    print('Packet bytes, binlog, trust function creators:',*cur.fetchone())
    cur.execute('SELECT ENGINE,COUNT(*),ROUND(SUM(DATA_LENGTH+INDEX_LENGTH)/1048576,2) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() GROUP BY ENGINE')
    for row in cur:
        print('Engine, count, estimated MiB:',*row)
    if 'MariaDB' not in version or tuple(map(int,version.split('.')[:2])) < (10,6) or charset!='utf8mb4':
        problems.append('version/charset')
    cur.execute("SHOW SESSION STATUS LIKE 'Ssl_cipher'")
    if not cur.fetchone()[1]:
        print('WARNING: no TLS. Use a protected tunnel or local socket for backups.')
    cur.execute('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')
    engines = dict(cur.fetchall())
    print('Non-InnoDB tables:',sum(x not in (None,'InnoDB') for x in engines.values()))
    if any(k.startswith('review_') for k in engines):
        problems.append('existing review tables: inspect installed version, never overlay an older draft')
    cur.execute('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')
    available=set(cur.fetchall())
    for tab,cols in REQUIRED.items():
        if tab in TABLES and engines.get(tab)!='InnoDB':
            problems.append(tab+' engine')
        for col in cols.split():
            if (tab,col) not in available:
                problems.append(tab+'.'+col)
    cur.execute('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')
    triggers={r[0] for r in cur}
    print('Existing triggers:',sorted(triggers))
    if any(t.startswith('tri91_review_') for t in triggers) or 'log_edit_history_queue_audio' not in triggers:
        problems.append('trigger conflict or missing audio queue')
    cur.execute("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='tri91_seed_review'")
    if cur.fetchone()[0]:
        problems.append('routine name collision')
    if not problems:
        for tab,date in zip(TABLES,['tripitaka91_dateadd','tripitaka91_dateconfirm','applied_at','tripitaka91_dateadd']):
            cur.execute(f"""SELECT COUNT(*),COUNT(CASE WHEN tripitaka91_book IS NULL OR tripitaka91_page IS NULL
              OR tripitaka91_line IS NULL OR tripitaka91_page_sub IS NULL OR CHAR_LENGTH(tripitaka91_page_sub)>5
              OR {date} IS NULL OR {date}=0 THEN 1 END) FROM {tab}""")
            total,bad=cur.fetchone()
            print(tab,total,'invalid=',bad)
            if bad:
                problems.append(tab+' data')
    if problems:
        sys.exit('BLOCKED: '+', '.join(problems))
    print('Structural checks passed. Validate installer privileges, host storage and restore before release.')


def stage_schema(db, cmd):
    """Recreate structure only. Never copy DEFINER accounts or client commands."""
    with db.cursor() as cur:
        cur.execute("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")
        tables=cur.fetchall()
        if len(tables)!=29:
            sys.exit("Schema drift: review staging scope")
        for name,engine in tables:
            if not re.fullmatch('[a-zA-Z0-9_]+',name) or engine not in ('MyISAM','InnoDB'):
                sys.exit('Unsupported table')
            cur.execute(f"SHOW CREATE TABLE `{name}`")
            ddl=cur.fetchone()[1]
            if not ddl.startswith(f"CREATE TABLE `{name}`") or re.search(r'(?i)\b(directory|connection|tablespace)\s*=',ddl):
                sys.exit('Unsupported storage option')
            subprocess.run(cmd,input=(ddl+';').encode(),check=True,stderr=subprocess.PIPE)
        cur.execute("""SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_STATEMENT
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND ACTION_TIMING='AFTER'""")
        expected={'log_edit_history_queue_audio':('log_edit_history','INSERT'),
                  'log_speak_audit_application':('log_speak','UPDATE')}
        triggers=[]
        for name,table,event,body in cur:
            if expected.pop(name,None)!=(table,event) or not body.startswith('BEGIN'):
                sys.exit('Unexpected trigger')
            triggers.append(f"CREATE TRIGGER {name} AFTER {event} ON {table} FOR EACH ROW {body}//")
        if expected:
            sys.exit('Missing triggers')
        return ('DELIMITER //\n'+'\n'.join(triggers)+'\nDELIMITER ;\n').encode()


def project(db, full=False):
    # Do not export free text, operator names, passwords, IPs or user rows.
    target = subprocess.check_output(['docker','inspect','--format','{{.HostConfig.NetworkMode}} {{.Config.Image}} {{.Id}}',TARGET],text=True).split()
    if target[0]!='none' or target[1] not in ('mariadb:10.6.20','mariadb:10.11'):
        sys.exit('Not an isolated rehearsal container')
    cmd=['docker','exec','-i',target[2],'mariadb','--binary-mode','--default-character-set=utf8mb4']
    subprocess.run(cmd,input=b'CREATE DATABASE rehearsal CHARACTER SET utf8mb4;',check=True)
    if full:
        triggers=stage_schema(db,cmd+['rehearsal'])
    with db.cursor(pymysql.cursors.SSCursor) as cur:
        for tab,cols in TABLES.items():
            fields=cols.split()
            types=[]
            expr=[]
            for field in fields:
                if field in ('applied_by','reverted_by','resolved_by','tripitaka91_user'):
                    typ,src='VARCHAR(150)', f"IF({field} IS NULL,NULL,'member')"
                    if full and field=='tripitaka91_user':
                        src=f"CONCAT('member-',ROW_NUMBER() OVER ())"
                elif field in ('tripitaka91_wordincorrect','tripitaka91_wordcorrect','book_detail_new','book_detail_before','book_detail_after'):
                    typ,src='VARCHAR(255)', f"IF({field} IS NULL,NULL,REPEAT('ก',CHAR_LENGTH({field})))"
                elif field=='tripitaka91_page_sub':
                    typ,src='VARCHAR(5)',field
                elif field=='source':
                    typ,src='VARCHAR(30)',f"IF({field}='bulk_auto_apply','bulk_auto_apply','other')"
                elif field.endswith('_at') or 'date' in field:
                    typ,src='TIMESTAMP NULL',field
                else:
                    typ,src='INT',field
                types.append(field+' '+typ+(' PRIMARY KEY' if field=='id' else ''))
                expr.append(src)
            if not full:
                subprocess.run(cmd+['rehearsal'],input=f"CREATE TABLE {tab} ({','.join(types)}) ENGINE=InnoDB;".encode(),check=True)
            elif tab=='log_edit_dispute':
                fields.append('tripitaka91_comment')
                expr.append("'redacted'")
            cur.execute(f"SELECT {','.join(expr)} FROM {tab}")
            while rows:=cur.fetchmany(3000):
                def literal(v):
                    if v is None:
                        return 'NULL'
                    return str(v) if isinstance(v,int) else "CONVERT(X'"+str(v).encode().hex()+"' USING utf8mb4)"
                tuples=','.join('('+','.join(map(literal,row))+')' for row in rows)
                sql=f"INSERT INTO {tab} ({','.join(fields)}) VALUES {tuples};"
                subprocess.run(cmd+['rehearsal'],input=sql.encode(),check=True,stderr=subprocess.PIPE)
            print('Projected',tab,flush=True)
    if full:
        subprocess.run(cmd+['rehearsal'],input=triggers,check=True,stderr=subprocess.PIPE)
        print('Staged 29 table definitions and two existing triggers')


def main():
    args=argparse.ArgumentParser()
    args.add_argument('--rehearse',action='store_true')
    args.add_argument('--full-schema',action='store_true',help='Use real table definitions in the offline lab only')
    opts=args.parse_args()
    with pymysql.connect(**production_db_config(),charset='utf8mb4',connect_timeout=10,read_timeout=60,autocommit=None) as db:
        with db.cursor() as cur:
            cur.execute('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')
            check(cur)
        if opts.rehearse or opts.full_schema:
            project(db,opts.full_schema)
        db.rollback()


if __name__=='__main__':
    try:
        main()
    except pymysql.MySQLError as exc:
        sys.exit('DB check failed: '+str(exc.args[0]))
