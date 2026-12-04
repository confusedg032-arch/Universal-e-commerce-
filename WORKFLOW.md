# Repository Workflow

## Branch Strategy

- **`main`** - Production-ready with all security fixes (commit 68744062)
- **`admin-ui-enhancements`** - Admin UI and security features (merged into main)
- **Feature branches** - Create from `main` for storefront work
- **`freebuff/181a0ca21430ca8be7e6a6f3`** - DO NOT MERGE (deletes 8,015 lines of core functionality including all security)

## Critical Rules

### ❌ DO NOT
1. Merge `freebuff/181a0ca21430ca8be7e6a6f3` - removes all security features
2. Commit to `main` without running all test suites
3. Push to `main` without backup
4. Merge storefront changes that bypass permission checks

### ✅ DO
1. Always run full test suite before merge
2. Create backup before major operations (`tar czf repo-backup-$(date +%d%m%Y).tar.gz .git universal-ecommerce/`)
3. Keep `count(Permissions::all()) === 12` intact
4. Use `'permission' => null` for admin routes needing dynamic checks
5. Implement email+IP lockout logic for admin security
6. Use database-backed login attempt counting (customer_login_attempts table)

## Test Commands

```bash
# Auth tests (67 checks)
cd universal-ecommerce && ~/php/php private/tests/auth_unit_test.php

# Storefront tests (118 checks)
cd universal-ecommerce && ~/php/php private/tests/storefront_test.php

# Security validators
node tooling/security-audit/validate-findings.cjs security-audit/universal-ecommerce/run-1/findings.json
node tooling/security-audit/validate-coverage-ledger.cjs security-audit/universal-ecommerce/run-1/coverage-ledger.json
```

## Recent Merged Changes (Dec 3, 2026)

From `admin-ui-enhancements` → `main`:
- Admin email lockout keyed by email+IP address
- Storefront database-backed login attempt counting
- 4 new admin API routes (`admin_security.php`)
- AuthController password check reordered for lockout
- `permissions.php` restored to 12-entry map
- 6 MD documentation artifacts created

## Test Results After Merge

- auth_unit_test.php: **ALL 67 PASS** ✅
- storefront_test.php: **118/118 PASS** ✅
- validate-findings.cjs: **PASS: 3 findings valid** ✅
- validate-coverage-ledger.cjs: **PASS: 10 coverage units valid** ✅

## Backup

- `repo-backup-dec3-2026.tar.gz` created and verified (3.1 MB)
- Create new backups before major operations:
  ```bash
  cd /workspace/chats/cebddb410f2c265621359bd1
  tar czf repo-backup-$(date +%d%m%Y).tar.gz .git universal-ecommerce/
  ```