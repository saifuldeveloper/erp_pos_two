@extends('backend.layout.main')
@section('content')

@if(session()->has('not_permitted'))
  <div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('not_permitted') }}</div>
@endif
@if(session()->has('message1'))
        <div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('message1') }}</div>
@endif
@if(session()->has('message2'))
        <div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('message2') }}</div>
@endif
@if(session()->has('message3'))
        <div class="alert alert-success alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('message3') }}</div>
@endif
<section class="forms">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <h4>{{trans('file.Update User Profile')}}</h4>
                    </div>
                    <div class="card-body">
                        <p class="italic"><small>{{trans('file.The field labels marked with * are required input fields')}}.</small></p>
                        {!! Form::open(['route' => ['user.profileUpdate', Auth::id()], 'method' => 'put']) !!}
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>{{trans('file.UserName')}} *</label>
                                    <input type="text" name="name" value="{{ old('name', $lims_user_data->name) }}" required class="form-control" />
                                    @if($errors->has('name'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('name') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label>{{trans('file.Email')}} *</label>
                                    <input type="email" name="email" value="{{ old('email', $lims_user_data->email) }}" required class="form-control">
                                    @if($errors->has('email'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('email') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label>{{trans('file.Phone Number')}} *</label>
                                    <input type="text" name="phone" value="{{ old('phone', $lims_user_data->phone) }}" required class="form-control" />
                                    @if($errors->has('phone'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('phone') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label>{{trans('file.Company Name')}}</label>
                                    <input type="text" name="company_name" value="{{ old('company_name', $lims_user_data->company_name) }}" class="form-control" />
                                    @if($errors->has('company_name'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('company_name') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <input type="submit" value="{{trans('file.submit')}}" class="btn btn-primary">
                                </div>
                            </div>
                        </div>
                        {!! Form::close() !!}
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <h4>{{trans('file.Change Password')}}</h4>
                    </div>
                    <div class="card-body">
                        {!! Form::open(['route' => ['user.password', Auth::id()], 'method' => 'put', 'id' => 'change-password-form']) !!}
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>{{trans('file.Current Password')}} *</label>
                                    <input type="password" name="current_pass" required class="form-control" />
                                    @if($errors->has('current_pass'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('current_pass') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label>{{trans('file.New Password')}} *</label>
                                    <input type="password" name="new_pass" minlength="4" required class="form-control">
                                    @if($errors->has('new_pass'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('new_pass') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label>{{trans('file.Confirm Password')}} *</label>
                                    <input type="password" name="confirm_pass" id="confirm_pass" minlength="4" required class="form-control">
                                    @if($errors->has('confirm_pass'))
                                    <span class="text-danger">
                                       <strong>{{ $errors->first('confirm_pass') }}</strong>
                                    </span>
                                    @endif
                                </div>
                                <div class="form-group">
                                    <div class="registrationFormAlert" id="divCheckPasswordMatch">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <input type="submit" value="{{trans('file.submit')}}" class="btn btn-primary">
                                </div>
                            </div>
                        </div>
                        {!! Form::close() !!}
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


@endsection

@push('scripts')
<script type="text/javascript">
    $("ul#setting").siblings('a').attr('aria-expanded','true');
    $("ul#setting").addClass("show");
    $("ul#setting #user-menu").addClass("active");

    function checkPasswordMatch() {
        var newPass = $('input[name="new_pass"]').val();
        var confirmPass = $('input[name="confirm_pass"]').val();

        if (!confirmPass && !newPass) {
            $("#divCheckPasswordMatch").html('');
            return true;
        }
        if (newPass !== confirmPass) {
            $("#divCheckPasswordMatch").html('<span class="text-danger">Password doesn\'t match!</span>');
            return false;
        }
        $("#divCheckPasswordMatch").html('<span class="text-success">Password matches!</span>');
        return true;
    }

    $('input[name="new_pass"], #confirm_pass').on('input', function(){
        checkPasswordMatch();
    });

    $('#change-password-form').on('submit', function(e) {
        if (!checkPasswordMatch()) {
            e.preventDefault();
            $('#confirm_pass').focus();
            return false;
        }
    });
</script>
@endpush
