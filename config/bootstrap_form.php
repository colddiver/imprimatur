<?php
/*
 * FormHelper templates for the admin: Bootstrap 5 markup.
 */
return [
    'inputContainer' => '<div class="mb-3 {{type}}{{required}}">{{content}}{{help}}</div>',
    'inputContainerError' => '<div class="mb-3 {{type}}{{required}} is-invalid">{{content}}{{error}}{{help}}</div>',
    'label' => '<label class="form-label"{{attrs}}>{{text}}</label>',
    'input' => '<input class="form-control" type="{{type}}" name="{{name}}"{{attrs}}>',
    'textarea' => '<textarea class="form-control" name="{{name}}"{{attrs}}>{{value}}</textarea>',
    'select' => '<select class="form-select" name="{{name}}"{{attrs}}>{{content}}</select>',
    'checkbox' => '<input class="form-check-input" type="checkbox" name="{{name}}" value="{{value}}"{{attrs}}>',
    'checkboxContainer' => '<div class="mb-3 form-check{{required}}">{{content}}{{help}}</div>',
    'nestingLabel' => '{{hidden}}{{input}}<label class="form-check-label"{{attrs}}>{{text}}</label>',
    'error' => '<div class="invalid-feedback d-block">{{content}}</div>',
    'submitContainer' => '<div class="mt-3">{{content}}</div>',
    'inputSubmit' => '<input class="btn btn-primary" type="{{type}}"{{attrs}}>',
    'button' => '<button{{attrs}}>{{text}}</button>',
];
