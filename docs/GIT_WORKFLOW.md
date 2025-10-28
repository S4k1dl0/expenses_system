# Git Workflow Guide

This document outlines the Git workflow and best practices for the Expenses Management System.

## 🌳 Branch Strategy

### Main Branches
- **`main`**: Production-ready code only
- **`develop`**: Integration branch for features

### Supporting Branches
- **`feature/*`**: New features and enhancements
- **`hotfix/*`**: Critical bug fixes for production
- **`release/*`**: Prepare releases (optional)

## 🔄 Workflow Process

### 1. Feature Development
```bash
# Start from develop branch
git checkout develop
git pull origin develop

# Create feature branch
git checkout -b feature/add-new-feature

# Work on feature
git add .
git commit -m "Add new feature: description"

# Push feature branch
git push origin feature/add-new-feature

# Create Pull Request to develop
# After review and approval, merge to develop
```

### 2. Hotfix Process
```bash
# Start from main branch
git checkout main
git pull origin main

# Create hotfix branch
git checkout -b hotfix/fix-critical-bug

# Fix the bug
git add .
git commit -m "Fix critical bug: description"

# Push hotfix branch
git push origin hotfix/fix-critical-bug

# Merge to both main and develop
git checkout main
git merge hotfix/fix-critical-bug
git push origin main

git checkout develop
git merge hotfix/fix-critical-bug
git push origin develop
```

### 3. Release Process
```bash
# Create release branch from develop
git checkout develop
git checkout -b release/v2.1.0

# Final testing and bug fixes
git add .
git commit -m "Prepare release v2.1.0"

# Merge to main
git checkout main
git merge release/v2.1.0
git tag -a v2.1.0 -m "Release version 2.1.0"
git push origin main --tags

# Merge back to develop
git checkout develop
git merge release/v2.1.0
git push origin develop
```

## 📝 Commit Message Guidelines

### Format
```
<type>(<scope>): <subject>

<body>

<footer>
```

### Types
- **feat**: New feature
- **fix**: Bug fix
- **docs**: Documentation changes
- **style**: Code style changes (formatting, etc.)
- **refactor**: Code refactoring
- **test**: Adding or updating tests
- **chore**: Maintenance tasks

### Examples
```bash
feat(batch): Add retry mechanism for failed batches

- Implement automatic retry for failed batch operations
- Add retry count tracking
- Update UI to show retry status

Closes #123

fix(auth): Fix session timeout issue

- Extend session timeout to 2 hours
- Add session refresh mechanism
- Update login redirect logic

docs(readme): Update installation instructions

- Add Git setup steps
- Update dependency requirements
- Fix formatting issues
```

## 🛡️ Pre-commit Hooks

The repository includes pre-commit hooks that automatically:
- Check PHP syntax errors
- Prevent committing sensitive files
- Detect large files (>10MB)
- Warn about TODO/FIXME comments

### Bypassing Hooks (Emergency Only)
```bash
git commit --no-verify -m "Emergency commit"
```

## 🔍 Code Review Process

### Before Creating Pull Request
1. **Self Review**: Review your own changes
2. **Test Locally**: Ensure all functionality works
3. **Update Documentation**: Update relevant docs
4. **Clean Commit History**: Squash if necessary

### Pull Request Guidelines
1. **Clear Title**: Descriptive title
2. **Detailed Description**: What, why, and how
3. **Screenshots**: For UI changes
4. **Testing Notes**: How to test the changes
5. **Breaking Changes**: Highlight any breaking changes

### Review Checklist
- [ ] Code follows project standards
- [ ] No security vulnerabilities
- [ ] Performance considerations
- [ ] Documentation updated
- [ ] Tests pass
- [ ] No merge conflicts

## 🏷️ Tagging Strategy

### Version Format
Use Semantic Versioning (SemVer): `MAJOR.MINOR.PATCH`

- **MAJOR**: Breaking changes
- **MINOR**: New features (backward compatible)
- **PATCH**: Bug fixes (backward compatible)

### Creating Tags
```bash
# Create annotated tag
git tag -a v2.1.0 -m "Release version 2.1.0"

# Push tags
git push origin --tags

# List tags
git tag -l
```

## 🚀 Deployment Workflow

### Development Environment
```bash
git checkout develop
git pull origin develop
# Deploy to dev server
```

### Staging Environment
```bash
git checkout release/v2.1.0
# Deploy to staging server
# Run tests and validation
```

### Production Environment
```bash
git checkout main
git pull origin main
# Deploy to production server
# Monitor and verify
```

## 🔧 Git Configuration

### Initial Setup
```bash
# Set user information
git config user.name "Your Name"
git config user.email "your.email@company.com"

# Set default branch
git config init.defaultBranch main

# Enable auto-rebase
git config pull.rebase true

# Set up aliases
git config alias.st status
git config alias.co checkout
git config alias.br branch
git config alias.ci commit
```

### Useful Aliases
```bash
# Add to ~/.gitconfig
[alias]
    st = status
    co = checkout
    br = branch
    ci = commit
    unstage = reset HEAD --
    last = log -1 HEAD
    visual = !gitk
    tree = log --graph --pretty=format:'%Cred%h%Creset -%C(yellow)%d%Creset %s %Cgreen(%cr) %C(bold blue)<%an>%Creset' --abbrev-commit
```

## 🆘 Common Git Commands

### Daily Workflow
```bash
# Check status
git status

# Add files
git add .
git add specific-file.php

# Commit changes
git commit -m "Your commit message"

# Push changes
git push origin branch-name

# Pull latest changes
git pull origin branch-name
```

### Branch Management
```bash
# List branches
git branch -a

# Switch branches
git checkout branch-name

# Create and switch
git checkout -b new-branch

# Delete branch
git branch -d branch-name
git push origin --delete branch-name
```

### Undoing Changes
```bash
# Unstage files
git reset HEAD file-name

# Discard local changes
git checkout -- file-name

# Undo last commit (keep changes)
git reset --soft HEAD~1

# Undo last commit (discard changes)
git reset --hard HEAD~1
```

## 📊 Git Statistics

### View Repository Stats
```bash
# Commit count by author
git shortlog -sn

# File change statistics
git diff --stat

# Repository size
git count-objects -vH
```

## 🔒 Security Best Practices

### What NOT to Commit
- Database credentials (`config/database.php`)
- Environment files (`.env`, `.env.local`)
- User uploaded files (`uploads/` directory)
- Log files (`*.log`)
- IDE configuration files
- OS-specific files (`.DS_Store`, `Thumbs.db`)

### Removing Sensitive Data
```bash
# Remove file from history
git filter-branch --force --index-filter 'git rm --cached --ignore-unmatch config/database.php' --prune-empty --tag-name-filter cat -- --all

# Alternative using git-filter-repo (recommended)
git filter-repo --path config/database.php --invert-paths
```

## 📚 Additional Resources

- [Git Documentation](https://git-scm.com/doc)
- [Atlassian Git Tutorials](https://www.atlassian.com/git/tutorials)
- [GitHub Flow](https://guides.github.com/introduction/flow/)
- [Semantic Versioning](https://semver.org/)

---

**Remember**: Good Git practices lead to better collaboration and easier maintenance!
